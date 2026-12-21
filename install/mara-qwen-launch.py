#!/usr/bin/env python3
"""Root opt-in for a simple existing qwen-image.service; validated launch settings.
The web helper can only call configure with seven typed values, never enable.
"""
import hashlib
import json
import os
import pwd
import re
import shlex
import stat
import subprocess
import sys
import tempfile
from pathlib import Path
from decimal import Decimal, InvalidOperation

UNIT = "qwen-image.service"
CONFIG_DIR = Path("/etc/mara-image")
CONFIG = CONFIG_DIR / "qwen-launch.json"
INSTALL_DIR = Path("/usr/local/libexec")
LAUNCHER = INSTALL_DIR / "mara-qwen-launch.py"
DROP_DIR = Path("/etc/systemd/system/qwen-image.service.d")
DROP_IN = DROP_DIR / "90-mara-image.conf"
CACHE_TYPES = ("auto", "f32", "f16", "q8_0", "q4_0")
RNG_TYPES = ("auto", "cuda", "cpu", "std_default")
OLD_LAUNCHER_SHA256 = "6e985289d6cea9c2d37da0e0625167c34d96a6360e21c9b675da2221771a00f3"
BACKUP_DIR = Path("/var/backups")
SWITCHES = {"--offload-to-cpu": "cpu_offload", "--diffusion-fa": "diffusion_fa",
            "-v": "verbose", "--verbose": "verbose"}
CACHE_KEY = "qwen_image_2_1_prefix_cache"
TYPE_KEY = "qwen_image_2_1_prefix_cache_type"
KEYS = {"vram_half_gib", "cpu_offload", "diffusion_fa", "prefix_cache", "cache_type", "verbose", "rng"}
LEGACY_KEYS = KEYS - {"rng"}
DROP_CONTENT = (
    "[Service]\nExecStart=\n"
    "ExecStart=/usr/bin/python3 -I /usr/local/libexec/mara-qwen-launch.py launch\n"
)

def validate(value):
    if not isinstance(value, dict) or set(value) != KEYS:
        raise ValueError("Invalid launch settings keys.")
    vram = value["vram_half_gib"]
    if type(vram) is not int or not 2 <= vram <= 128:
        raise ValueError("VRAM budget must be 1–64 GiB in half-GiB increments.")
    for key in ("cpu_offload", "diffusion_fa", "prefix_cache", "verbose"):
        if type(value[key]) is not bool:
            raise ValueError("Invalid boolean: " + key)
    if value["cache_type"] not in CACHE_TYPES:
        raise ValueError("Unsupported prefix cache type.")
    if value["rng"] not in RNG_TYPES:
        raise ValueError("Unsupported RNG type.")
    return dict(value)

def from_cli(args, current_rng="auto"):
    if len(args) not in (6, 7) or not re.fullmatch(r"[0-9]{1,3}", args[0]):
        raise ValueError("Invalid configuration arguments.")
    if any(args[i] not in ("0", "1") for i in (1, 2, 3, 5)):
        raise ValueError("Invalid boolean argument.")
    return validate(dict(vram_half_gib=int(args[0]), cpu_offload=args[1] == "1",
                         diffusion_fa=args[2] == "1", prefix_cache=args[3] == "1",
                         cache_type=args[4], verbose=args[5] == "1",
                         rng=args[6] if len(args) == 7 else current_rng))

def split_exec(argv):
    """Preserve all unmanaged arguments; refuse unsupported managed syntax."""
    if not argv or not Path(argv[0]).is_absolute() or Path(argv[0]).name != "sd-server":
        raise ValueError("ExecStart must directly run an absolute sd-server path.")
    base = [argv[0]]
    settings = dict(vram_half_gib=None, cpu_offload=False, diffusion_fa=False,
                    prefix_cache=True, cache_type="auto", verbose=False, rng="auto")
    other_model_args = []
    seen = set()
    i = 1
    while i < len(argv):
        arg = argv[i]
        if arg in SWITCHES:
            key = SWITCHES[arg]
            if key in seen:
                raise ValueError("Duplicate managed option: " + arg)
            seen.add(key)
            settings[key] = True
        elif arg in ("--max-vram", "--model-args", "--rng"):
            if arg in seen or i + 1 >= len(argv):
                raise ValueError("Missing or repeated managed option: " + arg)
            seen.add(arg)
            i += 1
            if arg == "--rng":
                if argv[i] not in RNG_TYPES[1:]:
                    raise ValueError("Unsupported RNG type.")
                settings["rng"] = argv[i]
            elif arg == "--max-vram":
                try:
                    vram = Decimal(argv[i]) * 2
                    if not vram.is_finite() or vram != vram.to_integral_value() or not 2 <= vram <= 128:
                        raise ValueError("Unsupported VRAM budget.")
                    settings["vram_half_gib"] = int(vram)
                except InvalidOperation as error:
                    raise ValueError("Unsupported VRAM budget.") from error
            else:
                model_keys = set()
                for pair in argv[i].split(","):
                    key, sep, value = pair.partition("=")
                    if not sep or not key or key in model_keys:
                        raise ValueError("Unsupported model-args syntax.")
                    model_keys.add(key)
                    if key == CACHE_KEY:
                        if value not in ("true", "false"):
                            raise ValueError("Unsupported prefix cache value.")
                        settings["prefix_cache"] = value == "true"
                    elif key == TYPE_KEY:
                        settings["cache_type"] = value
                    else:
                        other_model_args.append(pair)
        elif (arg in ("--fa", "--log-level") or
              any(arg.startswith(flag + "=") for flag in (*SWITCHES, "--max-vram", "--model-args", "--rng", "--fa", "--log-level"))):
            raise ValueError("Unsupported overlapping launch argument: " + arg)
        else:
            base.append(arg)
        i += 1
    return base, other_model_args, validate(settings)

def command(config):
    settings = validate(config["settings"])
    base = config["base_argv"]
    extra = config["other_model_args"]
    vram = settings["vram_half_gib"]
    args = [*base, "--max-vram", str(vram // 2) + (".5" if vram % 2 else "")]
    for key, flag in (("cpu_offload", "--offload-to-cpu"), ("diffusion_fa", "--diffusion-fa"), ("verbose", "-v")):
        if settings[key]:
            args.append(flag)
    if settings["rng"] != "auto":
        args.extend(("--rng", settings["rng"]))
    model_args = [*extra, CACHE_KEY + "=" + str(settings["prefix_cache"]).lower(),
                  TYPE_KEY + "=" + settings["cache_type"]]
    return [*args, "--model-args", ",".join(model_args)]

def parse_unit(text):
    """Only simple literal ExecStart lines; systemd syntax requiring expansion is refused."""
    lines = re.sub(r"\\\r?\n[ \t]*", " ", text).splitlines()
    section = None
    starts = []
    for line in lines:
        line = line.strip()
        if line.startswith("[") and line.endswith("]"):
            section = line[1:-1]
        elif section == "Service" and re.match(r"^ExecStart\s*=", line):
            starts.append(line.split("=", 1)[1].strip())
    if len(starts) != 1 or not starts[0] or re.search(r"[%$;\\]", starts[0]):
        raise ValueError("Unsupported or non-literal ExecStart. Review the unit manually.")
    return shlex.split(starts[0])

def trusted(path, directory=False):
    mode = path.lstat()
    correct_kind = stat.S_ISDIR(mode.st_mode) if directory else stat.S_ISREG(mode.st_mode)
    if not correct_kind or mode.st_uid != 0 or mode.st_mode & 0o022:
        raise ValueError("Path must be root-owned and not group/world writable: " + str(path))

def ensure_dir(path):
    if not path.exists():
        path.mkdir(mode=0o755)
    trusted(path, directory=True)

def atomic(path, content, mode):
    trusted(path.parent, directory=True)
    if path.exists() or path.is_symlink():
        trusted(path)
    fd, name = tempfile.mkstemp(prefix=".mara-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as stream:
            stream.write(content)
            stream.flush()
            os.fsync(stream.fileno())
            os.fchmod(stream.fileno(), mode)
        os.replace(name, path)
    finally:
        if os.path.exists(name):
            os.unlink(name)

def migrate_config(data):
    """Move a previously unmanaged RNG option out of the legacy base command."""
    if set(data["defaults"]) == LEGACY_KEYS and set(data["settings"]) == LEGACY_KEYS:
        base = []
        rng = "auto"
        argv = data["base_argv"]
        i = 0
        while i < len(argv):
            arg = argv[i]
            if arg == "--rng":
                if rng != "auto" or i + 1 >= len(argv) or argv[i + 1] not in RNG_TYPES[1:]:
                    raise ValueError("Unsupported legacy RNG argument.")
                i += 1
                rng = argv[i]
            elif arg.startswith("--rng="):
                raise ValueError("Unsupported legacy RNG syntax; review manually.")
            else:
                base.append(arg)
            i += 1
        data = dict(data, base_argv=base,
                    defaults=dict(data["defaults"], rng=rng),
                    settings=dict(data["settings"], rng=rng))
    validate(data["defaults"])
    validate(data["settings"])
    if any(arg == "--rng" or arg.startswith("--rng=") for arg in data["base_argv"]):
        raise ValueError("Unexpected unmanaged RNG argument.")
    return data

def read_config():
    trusted(CONFIG_DIR, directory=True)
    trusted(CONFIG)
    with CONFIG.open("rb") as stream:
        raw = stream.read(65537)
    if len(raw) > 65536:
        raise ValueError("Launch configuration too large.")
    return migrate_config(json.loads(raw))

def write_config(data):
    atomic(CONFIG, (json.dumps(data, ensure_ascii=False, indent=2) + "\n").encode(), 0o644)

def systemctl(*args):
    return subprocess.check_output(["/usr/bin/systemctl", *args], text=True).strip()

def prop(key):
    return systemctl("show", "--no-pager", "--property=" + key, "--value", UNIT)

def enable():
    if any(p.exists() or p.is_symlink() for p in (CONFIG, LAUNCHER, DROP_IN)):
        raise ValueError("Managed Qwen launch configuration already exists. Refusing overwrite.")
    if prop("LoadState") != "loaded" or prop("NeedDaemonReload") != "no":
        raise ValueError("Unit must be loaded and current.")
    if prop("DropInPaths") or prop("Type") not in ("simple", "exec"):
        raise ValueError("Only a simple existing unit without drop-ins is supported.")
    user = prop("User")
    if not user or pwd.getpwnam(user).pw_uid == 0:
        raise ValueError("Qwen must run as an existing non-root user.")
    fragment = Path(prop("FragmentPath"))
    trusted(fragment)
    argv = parse_unit(fragment.read_text())
    base, extra, defaults = split_exec(argv)
    if not os.access(base[0], os.X_OK):
        raise ValueError("sd-server executable not found.")
    data = dict(base_argv=base, other_model_args=extra, defaults=defaults, settings=defaults)
    for path in (CONFIG_DIR, INSTALL_DIR, DROP_DIR):
        ensure_dir(path)
    written = []
    try:
        atomic(LAUNCHER, Path(__file__).read_bytes(), 0o755)
        written.append(LAUNCHER)
        write_config(data)
        written.append(CONFIG)
        atomic(DROP_IN, DROP_CONTENT.encode(), 0o644)
        written.append(DROP_IN)
        systemctl("daemon-reload")
        if str(LAUNCHER) not in prop("ExecStart"):
            raise ValueError("Managed ExecStart did not become effective.")
    except BaseException:
        for path in reversed(written):
            path.unlink()
        systemctl("daemon-reload")
        raise
    print("Qwen launch settings enabled. Original unit preserved; no service restarted.")
    print("Current defaults:", json.dumps(defaults))

def check_drop_in():
    trusted(DROP_DIR, directory=True)
    trusted(DROP_IN)
    if DROP_IN.read_text() != DROP_CONTENT:
        raise ValueError("Managed Qwen drop-in changed; review it manually.")

def upgrade():
    """Root-only upgrade; preserve original settings and back up installed files."""
    check_drop_in()
    trusted(INSTALL_DIR, directory=True)
    trusted(LAUNCHER)
    data = read_config()
    new_launcher = Path(__file__).read_bytes()
    old_launcher = LAUNCHER.read_bytes()
    old_config = CONFIG.read_bytes()
    if old_launcher != new_launcher and hashlib.sha256(old_launcher).hexdigest() != OLD_LAUNCHER_SHA256:
        raise ValueError("Unrecognized installed Qwen launcher; no changes made.")
    if old_launcher == new_launcher and json.loads(old_config) == data:
        print("Qwen RNG launcher already up to date.")
        return
    trusted(BACKUP_DIR, directory=True)
    backup = Path(tempfile.mkdtemp(prefix="mara-qwen-rng-", dir=BACKUP_DIR))
    atomic(backup / "launcher.py", old_launcher, 0o600)
    atomic(backup / "qwen-launch.json", old_config, 0o600)
    try:
        # The new launcher can read both the old and new configuration.
        atomic(LAUNCHER, new_launcher, 0o755)
        write_config(data)
    except BaseException:
        atomic(CONFIG, old_config, 0o644)
        atomic(LAUNCHER, old_launcher, 0o755)
        raise
    print("Qwen RNG launcher upgraded; backup:", backup)
    print("No services restarted; original settings preserved.")

def configure(args):
    # A missing/disabled integration must not create a new root-owned configuration.
    check_drop_in()
    data = read_config()
    values = from_cli(args, data["settings"]["rng"])
    data["settings"] = values
    write_config(data)
    print("Qwen launch settings saved.")

def launch():
    if os.geteuid() == 0:
        raise ValueError("Refusing to run sd-server as root.")
    args = command(read_config())
    os.execv(args[0], args)

def main():
    if sys.argv[1:] == ["launch"]:
        launch()
    else:
        if os.geteuid() != 0:
            raise ValueError("Root is required.")
        if sys.argv[1:] == ["enable"]:
            enable()
        elif sys.argv[1:] == ["upgrade"]:
            upgrade()
        elif len(sys.argv) > 1 and sys.argv[1] == "configure":
            configure(sys.argv[2:])
        else:
            raise ValueError("Usage: enable/upgrade (administrator only), configure (helper only), launch (service user).")

if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        print("Qwen launch: " + str(error), file=sys.stderr)
        sys.exit(1)
