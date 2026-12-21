"""Isolated Forge launch tests; no GPU or real service changes."""
import importlib.util
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location("mara_forge_launch", ROOT / "install/mara-forge-launch.py")
launch = importlib.util.module_from_spec(spec)
spec.loader.exec_module(launch)
UNIT = """[Service]
User=tamas
ExecStart=/bin/bash webui.sh --listen --port 7860
"""
USER_SCRIPT = '''#export COMMANDLINE_ARGS="--medvram"
export COMMANDLINE_ARGS="--api --listen --port 7861 --enable-insecure-extension-access"
'''

def fixture(folder):
    (folder/"backend").mkdir()
    (folder/"backend"/"args.py").write_text("\n".join(f'parser.add_argument("{flag}", action="store_true")' for flag in sorted(launch.MANAGED)))
    (folder/"webui.sh").write_text('source "$SCRIPT_DIR"/webui-user.sh\n"${python_cmd}" -u "${LAUNCH_SCRIPT}" "$@"\n')
    (folder/"webui-user.sh").write_text(USER_SCRIPT)

class LaunchTests(unittest.TestCase):
    def config(self, working=Path('/home/tamas/AI/stable-diffusion-webui-forge')):
        base, defaults = launch.split_exec(launch.parse_unit(UNIT), working)
        return dict(base_argv=base,working_directory=str(working),defaults=defaults,settings=defaults.copy())

    def test_existing_defaults(self):
        data = self.config()
        self.assertEqual(data["defaults"], {**{k:"auto" for k in launch.MODES},**{k:False for k in launch.SWITCHES}})
        self.assertEqual(launch.command(data),["/bin/bash","webui.sh","--listen","--port","7860"])

    def test_managed_modes_and_switches(self):
        data = self.config()
        data["settings"] = launch.from_cli(["low","pytorch","force","1","1","0","1","0"])
        self.assertEqual(launch.command(data),data["base_argv"]+[
            "--always-low-vram","--attention-pytorch","--force-upcast-attention",
            "--always-offload-from-vram","--cuda-malloc","--pin-shared-memory"])
        self.assertEqual(data["defaults"]["vram_mode"],"auto")
        base, defaults = launch.split_exec(launch.command(data),Path(data["working_directory"]))
        self.assertEqual(base,data["base_argv"])
        self.assertEqual(defaults,data["settings"])

    def test_reject_invalid_and_conflicting(self):
        for args in (["low;id","auto","auto","0","0","0","0","0"],
                     ["auto","--attention-quad","auto","0","0","0","0","0"],
                     ["auto","auto","auto","true","0","0","0","0"],
                     ["auto","auto","auto","0","0","0","0","0","extra"]):
            with self.assertRaises(ValueError):
                launch.from_cli(args)
        for flagset in (["--always-low-vram","--always-high-vram"],["--medvram"],["--cuda-stream=true"]):
            with self.assertRaises(ValueError):
                launch.split_exec(launch.parse_unit(UNIT)+flagset,Path("/forge"))
        with self.assertRaises(ValueError):
            launch.parse_unit(UNIT.replace("7860","$PORT"))
        with self.assertRaises(ValueError):
            launch.split_exec(["/bin/bash","-c","evil"],Path("/forge"))

    def test_verify_realistic_user_script(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            launch.verify_forge(folder)
            self.assertEqual((folder/"webui-user.sh").read_text(),USER_SCRIPT)
            for extra in ("--always-low-vram","--medvram","--xformers","--cuda-stream"):
                (folder/"webui-user.sh").write_text(f'export COMMANDLINE_ARGS="--api {extra}"\n')
                with self.assertRaises(ValueError):
                    launch.verify_forge(folder)
            (folder/"webui-user.sh").write_text('export COMMANDLINE_ARGS="$OTHER --api"\n')
            with self.assertRaises(ValueError):
                launch.verify_forge(folder)
            (folder/"webui-user.sh").write_text(USER_SCRIPT)
            (folder/"backend"/"args.py").write_text('parser.add_argument("--attention-pytorch")')
            with self.assertRaises(ValueError):
                launch.verify_forge(folder)

    def test_enable_preserves_original_and_rolls_back(self):
        for fail in (False,True):
            with self.subTest(fail=fail), tempfile.TemporaryDirectory() as tmp:
                folder = Path(tmp)
                working=folder/"forge";working.mkdir();fixture(working)
                original=folder/"sd-forge.service";original.write_text(UNIT)
                config_dir=folder/"conf"; launch_dir=folder/"bin"; drop_dir=folder/"unit.d"
                config=config_dir/"launch.json"; launcher=launch_dir/"launch.py"; drop=drop_dir/"90-mara-image.conf"
                values={"LoadState":"loaded","NeedDaemonReload":"no","DropInPaths":"",
                        "Type":"simple","User":"tamas","WorkingDirectory":str(working),
                        "FragmentPath":str(original),"ExecStart":"" if fail else str(launcher)}
                with patch.object(launch,"CONFIG_DIR",config_dir), patch.object(launch,"CONFIG",config), \
                     patch.object(launch,"INSTALL_DIR",launch_dir), patch.object(launch,"LAUNCHER",launcher), \
                     patch.object(launch,"DROP_DIR",drop_dir), patch.object(launch,"DROP_IN",drop), \
                     patch.object(launch,"trusted"), patch.object(launch,"prop",side_effect=values.__getitem__), \
                     patch.object(launch.pwd,"getpwnam",return_value=type("User",(),{"pw_uid":1000})()), \
                     patch.object(launch,"systemctl") as systemctl:
                    if fail:
                        with self.assertRaises(ValueError):
                            launch.enable()
                        self.assertFalse(any(path.exists() for path in (launcher,config,drop)))
                    else:
                        launch.enable()
                        self.assertTrue(all(path.exists() for path in (launcher,config,drop)))
                        self.assertEqual(launch.read_config()["settings"],self.config(working)["settings"])
                        self.assertEqual(drop.read_text(),launch.DROP_CONTENT)
                    self.assertEqual(original.read_text(),UNIT)
                    self.assertEqual((working/"webui-user.sh").read_text(),USER_SCRIPT)
                    self.assertTrue(all(call.args==("daemon-reload",) for call in systemctl.call_args_list))

    def test_configure_atomic_and_no_systemd(self):
        with tempfile.TemporaryDirectory() as tmp:
            directory=Path(tmp);config=directory/"forge-launch.json";drop=directory/"90-mara-image.conf"
            drop.write_text(launch.DROP_CONTENT)
            with patch.object(launch,"CONFIG_DIR",directory), patch.object(launch,"CONFIG",config), \
                 patch.object(launch,"DROP_DIR",directory), patch.object(launch,"DROP_IN",drop), \
                 patch.object(launch,"trusted"), patch.object(launch,"systemctl") as systemctl:
                launch.write_config(self.config())
                original=config.read_bytes()
                with self.assertRaises(ValueError):
                    launch.configure(["low;id","auto","auto","1","0","0","0","0"])
                self.assertEqual(config.read_bytes(),original)
                launch.configure(["low","pytorch","auto","1","0","0","0","0"])
                data=launch.read_config()
                self.assertEqual(data["settings"]["vram_mode"],"low")
                self.assertEqual(data["defaults"]["vram_mode"],"auto")
                self.assertEqual(data["base_argv"],self.config()["base_argv"])
                systemctl.assert_not_called()
                self.assertFalse(any(directory.glob(".mara-*")))
                drop.write_text("changed")
                with self.assertRaises(ValueError):
                    launch.configure(["auto","auto","auto","0","0","0","0","0"])

if __name__=="__main__":
    unittest.main()
