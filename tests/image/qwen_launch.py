"""Isolated launch validation tests: no systemd changes or GPU processes."""
import importlib.util
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location("mara_qwen_launch", ROOT / "install/mara-qwen-launch.py")
launch = importlib.util.module_from_spec(spec)
spec.loader.exec_module(launch)

UNIT = r"""[Unit]
Description=Qwen Image
[Service]
User=tamas
ExecStart=/home/tamas/stable-diffusion.cpp/build/bin/sd-server \
    --listen-ip 127.0.0.1 --listen-port 7866 \
    --diffusion-model /mnt/AI-Storage/models/qwen-image-2.1/qwen-image-2.1-UC-Q4_K_M.gguf \
    --llm /mnt/AI-Storage/models/qwen-image-2.1/qwen3vl_8b_int8_convrot.safetensors \
    --vae /mnt/AI-Storage/models/qwen-image-2.1/qwen_image_2.1_vae_bf16.safetensors \
    --offload-to-cpu --max-vram 9 --diffusion-fa \
    -W 1024 -H 1024 --steps 20 --cfg-scale 1 --sampling-method euler -v
"""

class LaunchTests(unittest.TestCase):
    def config(self):
        base, extra, defaults = launch.split_exec(launch.parse_unit(UNIT))
        return dict(base_argv=base, other_model_args=extra,
                    defaults=defaults, settings=defaults.copy())

    def test_existing_defaults_and_preservation(self):
        data = self.config()
        self.assertEqual(data["defaults"], dict(vram_half_gib=18, cpu_offload=True,
            diffusion_fa=True, prefix_cache=True, cache_type="auto", verbose=True, rng="auto"))
        result = launch.command(data)
        self.assertEqual(result[:len(data["base_argv"])], data["base_argv"])
        self.assertNotIn("--rng", result)
        self.assertIn("--offload-to-cpu", result)
        self.assertIn("--diffusion-fa", result)
        self.assertIn("-v", result)
        self.assertEqual(result[result.index("--max-vram")+1], "9")
        self.assertIn("qwen_image_2_1_prefix_cache=true", result[-1])

    def test_toggle_and_quantization(self):
        data = self.config()
        data["settings"] = launch.from_cli(["17","0","0","0","q8_0","0","cpu"])
        result = launch.command(data)
        for flag in ("--offload-to-cpu","--diffusion-fa","-v"):
            self.assertNotIn(flag,result)
        self.assertEqual(result[result.index("--max-vram")+1],"8.5")
        self.assertEqual(result[result.index("--rng")+1],"cpu")
        self.assertIn("qwen_image_2_1_prefix_cache=false",result[-1])
        self.assertIn("qwen_image_2_1_prefix_cache_type=q8_0",result[-1])
        self.assertEqual(data["defaults"]["vram_half_gib"],18)

    def test_preserve_other_model_args(self):
        argv = launch.parse_unit(UNIT) + ["--model-args",
            "other_option=true,qwen_image_2_1_prefix_cache=false,qwen_image_2_1_prefix_cache_type=f16"]
        base, extra, default = launch.split_exec(argv)
        result = launch.command(dict(base_argv=base,other_model_args=extra,settings=default))
        self.assertEqual(result.count("--model-args"),1)
        self.assertIn("other_option=true",result[-1])
        self.assertIn("qwen_image_2_1_prefix_cache=false",result[-1])
        self.assertIn("qwen_image_2_1_prefix_cache_type=f16",result[-1])

    def test_reject_injection_and_invalid_ranges(self):
        for bad in (["18;id","1","1","1","auto","1"],
                    ["18","1","1","1","auto;id","1"],
                    ["0","1","1","1","auto","1"],
                    ["129","1","1","1","auto","1"],
                    ["18","true","1","1","auto","1"],
                    ["18","1","1","1","auto","1","oops"],
                    ["18","1","1","1","auto","1","cuda;id"]):
            with self.subTest(bad=bad), self.assertRaises(ValueError):
                launch.from_cli(bad)
        for bad in (UNIT.replace("7866","$PORT"), UNIT.replace("7866","%i"),
                    UNIT+"ExecStart=/bin/false\n"):
            with self.assertRaises(ValueError):
                launch.parse_unit(bad)
        for args in (["--max-vram","9"], ["--fa"], ["--log-level","debug"]):
            with self.assertRaises(ValueError):
                launch.split_exec(launch.parse_unit(UNIT)+args)
        with self.assertRaises(ValueError):
            launch.split_exec(["/bin/bash","-c","sd-server"])

    def test_rng_migration_and_original_explicit_default(self):
        for rng in ("auto", "cuda", "cpu", "std_default"):
            with self.subTest(rng=rng):
                data = self.config()
                for key in ("defaults", "settings"):
                    data[key].pop("rng")
                if rng != "auto":
                    data["base_argv"] += ["--rng", rng]
                migrated = launch.migrate_config(data)
                self.assertEqual(migrated["defaults"]["rng"], rng)
                self.assertEqual(migrated["settings"]["rng"], rng)
                self.assertNotIn("--rng", migrated["base_argv"])
                result = launch.command(migrated)
                self.assertEqual(result.count("--rng"), int(rng != "auto"))
                if rng != "auto":
                    self.assertEqual(result[result.index("--rng") + 1], rng)
                    base, extra, defaults = launch.split_exec(launch.parse_unit(UNIT) + ["--rng", rng])
                    self.assertEqual(defaults["rng"], rng)
                    self.assertNotIn("--rng", base)

    def test_upgrade_preserves_and_backs_up(self):
        import hashlib
        import json
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            config = directory / "qwen-launch.json"
            launcher = directory / "launcher.py"
            drop = directory / "90-mara-image.conf"
            drop.write_text(launch.DROP_CONTENT)
            old_launcher = b"old-launcher-fixture"
            launcher.write_bytes(old_launcher)
            data = self.config()
            for group in ("defaults", "settings"):
                data[group].pop("rng")
            data["settings"]["cache_type"] = "q8_0"
            data["base_argv"] += ["--rng", "cpu"]
            config.write_text(json.dumps(data))
            old_config = config.read_bytes()
            with patch.object(launch,"CONFIG_DIR",directory), patch.object(launch,"CONFIG",config), \
                 patch.object(launch,"INSTALL_DIR",directory), patch.object(launch,"LAUNCHER",launcher), \
                 patch.object(launch,"DROP_DIR",directory), patch.object(launch,"DROP_IN",drop), \
                 patch.object(launch,"BACKUP_DIR",directory), patch.object(launch,"trusted"), \
                 patch.object(launch,"systemctl") as systemctl:
                with self.assertRaises(ValueError):
                    launch.upgrade()
                self.assertEqual(launcher.read_bytes(), old_launcher)
                self.assertEqual(config.read_bytes(), old_config)
                with patch.object(launch,"OLD_LAUNCHER_SHA256",hashlib.sha256(old_launcher).hexdigest()):
                    launch.upgrade()
                    saved = launch.read_config()
                    self.assertEqual(saved["settings"]["rng"], "cpu")
                    self.assertEqual(saved["settings"]["cache_type"], "q8_0")
                    self.assertEqual(saved["defaults"]["cache_type"], "auto")
                    backups = list(directory.glob("mara-qwen-rng-*"))
                    self.assertEqual(len(backups), 1)
                    self.assertEqual((backups[0]/"launcher.py").read_bytes(),old_launcher)
                    self.assertEqual((backups[0]/"qwen-launch.json").read_bytes(),old_config)
                    launch.upgrade()
                    self.assertEqual(len(list(directory.glob("mara-qwen-rng-*"))),1)
                systemctl.assert_not_called()

    def test_enable_preserves_original_and_rolls_back(self):
        for fail in (False, True):
            with self.subTest(fail=fail), tempfile.TemporaryDirectory() as tmp:
                folder = Path(tmp)
                original = folder / "qwen-image.service"
                original.write_text(UNIT)
                config_dir = folder / "conf"
                launch_dir = folder / "bin"
                drop_dir = folder / "unit.d"
                config = config_dir / "launch.json"
                launcher = launch_dir / "launch.py"
                drop = drop_dir / "90-mara-image.conf"
                values = {"LoadState":"loaded","NeedDaemonReload":"no","DropInPaths":"",
                          "Type":"simple","User":"tamas","FragmentPath":str(original),
                          "ExecStart":"" if fail else str(launcher)}
                with patch.object(launch,"CONFIG_DIR",config_dir), patch.object(launch,"CONFIG",config), \
                     patch.object(launch,"INSTALL_DIR",launch_dir), patch.object(launch,"LAUNCHER",launcher), \
                     patch.object(launch,"DROP_DIR",drop_dir), patch.object(launch,"DROP_IN",drop), \
                     patch.object(launch,"trusted"), patch.object(launch,"prop",side_effect=values.__getitem__), \
                     patch.object(launch.pwd,"getpwnam",return_value=type("User",(),{"pw_uid":1000})()), \
                     patch.object(launch.os,"access",return_value=True), patch.object(launch,"systemctl") as systemctl:
                    if fail:
                        with self.assertRaises(ValueError):
                            launch.enable()
                        self.assertFalse(any(path.exists() for path in (launcher,config,drop)))
                    else:
                        launch.enable()
                        self.assertTrue(all(path.exists() for path in (launcher,config,drop)))
                        self.assertEqual(launch.read_config()["settings"],self.config()["settings"])
                        self.assertEqual(drop.read_text(),launch.DROP_CONTENT)
                    self.assertEqual(original.read_text(),UNIT)
                    self.assertTrue(all(call.args==("daemon-reload",) for call in systemctl.call_args_list))

    def test_configure_atomic_and_no_systemd(self):
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            config = directory / "qwen-launch.json"
            drop = directory / "90-mara-image.conf"
            drop.write_text(launch.DROP_CONTENT)
            with patch.object(launch,"CONFIG_DIR",directory), patch.object(launch,"CONFIG",config), \
                 patch.object(launch,"DROP_DIR",directory), patch.object(launch,"DROP_IN",drop), \
                 patch.object(launch,"trusted"), patch.object(launch,"systemctl") as systemctl:
                launch.write_config(self.config())
                original=config.read_bytes()
                with self.assertRaises(ValueError):
                    launch.configure(["18","1","1","1","q8_0;id","1"])
                self.assertEqual(config.read_bytes(),original)
                launch.configure(["20","1","1","1","q8_0","0","cuda"])
                data=launch.read_config()
                self.assertEqual(data["settings"]["cache_type"],"q8_0")
                self.assertEqual(data["settings"]["rng"],"cuda")
                # Old helper clients must preserve the selected RNG.
                launch.configure(["20","1","1","1","q8_0","0"])
                self.assertEqual(launch.read_config()["settings"]["rng"],"cuda")
                self.assertEqual(data["defaults"]["cache_type"],"auto")
                self.assertEqual(data["base_argv"],self.config()["base_argv"])
                systemctl.assert_not_called()
                self.assertFalse(any(directory.glob(".mara-*")))
                drop.write_text("changed")
                with self.assertRaises(ValueError):
                    launch.configure(["20","1","1","1","auto","1"])

if __name__ == "__main__":
    unittest.main()
