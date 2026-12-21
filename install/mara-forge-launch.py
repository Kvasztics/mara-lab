#!/usr/bin/env python3
"""Root opt-in for a simple existing sd-forge.service.
Web requests can only configure eight typed settings; no shell code is accepted.
"""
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

UNIT = "sd-forge.service"
CONFIG_DIR = Path("/etc/mara-image")
CONFIG = CONFIG_DIR / "forge-launch.json"
INSTALL_DIR = Path("/usr/local/libexec")
LAUNCHER = INSTALL_DIR / "mara-forge-launch.py"
DROP_DIR = Path("/etc/systemd/system/sd-forge.service.d")
DROP_IN = DROP_DIR / "90-mara-image.conf"
MODES = {
    "vram_mode": {"auto": None, "high": "--always-high-vram", "normal": "--always-normal-vram",
                  "low": "--always-low-vram", "none": "--always-no-vram"},
    "attention": {"auto": None, "split": "--attention-split", "quad": "--attention-quad",
                  "pytorch": "--attention-pytorch"},
    "upcast": {"auto": None, "force": "--force-upcast-attention", "disable": "--disable-attention-upcast"},
}
SWITCHES = {"offload": "--always-offload-from-vram", "cuda_malloc": "--cuda-malloc",
            "cuda_stream": "--cuda-stream", "pin_shared_memory": "--pin-shared-memory",
            "disable_xformers": "--disable-xformers"}
KEYS = set(MODES) | set(SWITCHES)
MANAGED = {flag for modes in MODES.values() for flag in modes.values() if flag} | set(SWITCHES.values())
# Legacy WebUI aliases overlap with native Forge settings; do not silently override them.
LEGACY = {"--medvram", "--medvram-sdxl", "--lowvram", "--always-cpu", "--always-gpu",
          "--xformers", "--force-enable-xformers", "--xformers-flash-attention",
          "--opt-split-attention", "--opt-sub-quad-attention", "--opt-split-attention-invokeai",
          "--opt-split-attention-v1", "--opt-sdp-attention", "--opt-sdp-no-mem-attention",
          "--disable-opt-split-attention"}
DROP_CONTENT = (
    "[Service]\nExecStart=\n"
    "ExecStart=/usr/bin/python3 -I /usr/local/libexec/mara-forge-launch.py launch\n"
)

def validate(value):
    if not isinstance(value, dict) or set(value) != KEYS:
        raise ValueError("Invalid Forge launch settings keys.")
    for key, modes in MODES.items():
        if not isinstance(value[key], str) or value[key] not in modes:
            raise ValueError("Invalid Forge mode: " + key)
    for key in SWITCHES:
        if type(value[key]) is not bool:
            raise ValueError("Invalid Forge boolean: " + key)
    return dict(value)

def from_cli(args):
    if len(args) != 8 or any(value not in ("0", "1") for value in args[3:]):
        raise ValueError("Invalid Forge configuration arguments.")
    return validate(dict(zip([*MODES, *SWITCHES], [*args[:3], *(v == "1" for v in args[3:])])))

def reject_overlap(args):
    if any(arg.split("=", 1)[0] in MANAGED | LEGACY for arg in args):
        raise ValueError("Conflicting Forge optimization in COMMANDLINE_ARGS. Review webui-user.sh/environment.")

def read_source(path):
    if not path.is_file():
        raise ValueError("Missing or non-regular Forge source: " + path.name)
    with path.open("rb") as stream:
        raw = stream.read(2097153)
    if len(raw) > 2097152:
        raise ValueError("Forge source too large: " + path.name)
    return raw.decode("utf-8")

def verify_forge(working):
    script = read_source(working / "webui.sh")
    if 'webui-user.sh' not in script or '"$@"' not in script:
        raise ValueError("Unsupported Forge webui.sh launch mechanism.")
    source = read_source(working / "backend/args.py")
    for flag in MANAGED:
        if not re.search(r"add_argument\(\s*['\"]" + re.escape(flag) + r"['\"]", source):
            raise ValueError("Forge version lacks managed option: " + flag)
    user_script = working / "webui-user.sh"
    if user_script.exists():
        lines = [line.strip() for line in read_source(user_script).splitlines()
                 if line.strip() and not line.lstrip().startswith("#")]
        assignments = [line for line in lines if re.search(r"\bCOMMANDLINE_ARGS\b", line)]
        if assignments:
            if len(assignments) != 1:
                raise ValueError("Dynamic or multiple COMMANDLINE_ARGS are not supported.")
            match = re.fullmatch(r"(?:export\s+)?COMMANDLINE_ARGS\s*=\s*(['\"])([^\n]*)\1\s*", assignments[0])
            if not match or re.search(r"[$`\\]", match[2]):
                raise ValueError("Only literal COMMANDLINE_ARGS are supported.")
            # shlex handles quoted arguments; this never executes the user script.
            reject_overlap(shlex.split(match[2]))

def split_exec(argv, working):
    if len(argv) < 2 or argv[0] not in ("/bin/bash", "/usr/bin/bash"):
        raise ValueError("ExecStart must directly run bash webui.sh.")
    script = Path(argv[1])
    script = script if script.is_absolute() else working / script
    if script.resolve() != (working / "webui.sh").resolve():
        raise ValueError("ExecStart does not use this Forge webui.sh.")
    settings = {**{key: "auto" for key in MODES}, **{key: False for key in SWITCHES}}
    choices = {flag: (key, mode) for key, options in MODES.items()
               for mode, flag in options.items() if flag}
    choices.update({flag: (key, True) for key, flag in SWITCHES.items()})
    seen = set()
    base = argv[:2]
    for arg in argv[2:]:
        if arg in choices:
            key, value = choices[arg]
            if key in seen:
                raise ValueError("Repeated or conflicting Forge option: " + arg)
            seen.add(key)
            settings[key] = value
        elif arg.split("=", 1)[0] in MANAGED | LEGACY:
            raise ValueError("Unsupported overlapping Forge option: " + arg)
        else:
            base.append(arg)
    return base, validate(settings)

def command(config):
    settings = validate(config["settings"])
    args = list(config["base_argv"])
    for key, modes in MODES.items():
        flag = modes[settings[key]]
        if flag:
            args.append(flag)
    for key, flag in SWITCHES.items():
        if settings[key]:
            args.append(flag)
    return args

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

def read_config():
    trusted(CONFIG_DIR, directory=True)
    trusted(CONFIG)
    with CONFIG.open("rb") as stream:
        raw = stream.read(65537)
    if len(raw) > 65536:
        raise ValueError("Launch configuration too large.")
    data = json.loads(raw)
    validate(data["defaults"])
    validate(data["settings"])
    return data

def write_config(data):
    atomic(CONFIG, (json.dumps(data, ensure_ascii=False, indent=2) + "\n").encode(), 0o644)

def systemctl(*args):
    return subprocess.check_output(["/usr/bin/systemctl", *args], text=True).strip()

def prop(key):
    return systemctl("show", "--no-pager", "--property=" + key, "--value", UNIT)

def enable():
    if any(p.exists() or p.is_symlink() for p in (CONFIG, LAUNCHER, DROP_IN)):
        raise ValueError("Managed Forge launch configuration already exists. Refusing overwrite.")
    if prop("LoadState") != "loaded" or prop("NeedDaemonReload") != "no":
        raise ValueError("Unit must be loaded and current.")
    if prop("DropInPaths") or prop("Type") not in ("simple", "exec"):
        raise ValueError("Only a simple existing unit without drop-ins is supported.")
    user = prop("User")
    if not user or pwd.getpwnam(user).pw_uid == 0:
        raise ValueError("Forge must run as an existing non-root user.")
    fragment = Path(prop("FragmentPath"))
    trusted(fragment)
    working = Path(prop("WorkingDirectory"))
    if not working.is_absolute() or not working.is_dir():
        raise ValueError("Forge WorkingDirectory must be an existing absolute path.")
    verify_forge(working)
    base, defaults = split_exec(parse_unit(fragment.read_text()), working)
    data = dict(base_argv=base, working_directory=str(working),
                defaults=defaults, settings=defaults.copy())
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
    print("Forge launch settings enabled. Original unit and user script preserved; no service restarted.")
    print("Current defaults:", json.dumps(defaults))

def configure(args):
    values = from_cli(args)
    # A missing/disabled integration must not create a new root-owned configuration.
    trusted(DROP_DIR, directory=True)
    trusted(DROP_IN)
    if DROP_IN.read_text() != DROP_CONTENT:
        raise ValueError("Managed Forge drop-in changed; review it manually.")
    data = read_config()
    data["settings"] = values
    write_config(data)
    print("Forge launch settings saved.")

def launch():
    if os.geteuid() == 0:
        raise ValueError("Refusing to run Forge as root.")
    data = read_config()
    working = Path(data["working_directory"])
    if Path.cwd().resolve() != working.resolve():
        raise ValueError("Unexpected Forge working directory.")
    verify_forge(working)
    reject_overlap(shlex.split(os.environ.get("COMMANDLINE_ARGS", "")))
    args = command(data)
    os.execv(args[0], args)

def main():
    if sys.argv[1:] == ["launch"]:
        launch()
    else:
        if os.geteuid() != 0:
            raise ValueError("Root is required.")
        if sys.argv[1:] == ["enable"]:
            enable()
        elif len(sys.argv) > 1 and sys.argv[1] == "configure":
            configure(sys.argv[2:])
        else:
            raise ValueError("Usage: enable (administrator only), configure (helper only), launch (service user).")

if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        print("Forge launch: " + str(error), file=sys.stderr)
        sys.exit(1)
