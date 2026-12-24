"""Read-only installer checks and isolated source-copy tests; no apt/system changes."""
from pathlib import Path
import os
import re
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
INSTALL = (ROOT / 'install/install.sh').read_text()
SCHEMA = (ROOT / 'install/schema.sql').read_text()


class InstallerFreshTests(unittest.TestCase):
    def test_shell_syntax(self):
        for path in (ROOT / 'install').glob('*.sh'):
            subprocess.run(['bash', '-n', str(path)], check=True)

    def test_fresh_schema_matches_current_features(self):
        for name in ['chat_messages', 'chat_sessions', 'models', 'models_psyche', 'rag_chunks', 'rag_documents', 'settings', 'users', 'voices', 'model_tool_settings', 'emotional_states']:
            self.assertRegex(SCHEMA, r'CREATE TABLE (?:IF NOT EXISTS )?`?' + name + r'`?\s*\(')
        for table, field in [('models', 'mmproj'), ('models', 'card_data'), ('chat_sessions', 'notes'), ('rag_documents', 'source_fetched_at')]:
            definition = re.search(r'CREATE TABLE `' + table + r'` \((.*?)\n\)', SCHEMA, re.S).group(1)
            self.assertIn('`' + field + '`', definition)
        migration = (ROOT / 'install/migrations/20261004_emotional_ball.sql').read_text()
        self.assertIn(migration, SCHEMA)
        self.assertLess(SCHEMA.index('CREATE TABLE IF NOT EXISTS emotional_states'), SCHEMA.index('\nCOMMIT;'))
        self.assertNotIn('`maralab`.', SCHEMA)  # Alternate DB name must work.

    def test_source_copy_excludes_runtime_and_credentials(self):
        command = re.search(r'^tar -C .*?\| tar -C .*? -xf -$', INSTALL, re.M | re.S).group(0)
        # Begin at the actual copy pipeline, not any earlier text mentioning tar.
        command = command[command.index('tar -C "$SOURCE"'):]
        with tempfile.TemporaryDirectory() as temp:
            source, target = Path(temp) / 'source tree', Path(temp) / 'target tree'
            source.mkdir(); target.mkdir()
            files = {'core/Example.php': '<?php', 'install/schema.sql': 'schema', 'config/config_example.php': 'example',
                     'config/config.php': 'private', '.env': 'private', '.env.local': 'private', 'var/cache/private.json': 'private',
                     'public/genimages/private.png': 'private', 'public/assets/img/default.png': 'default', '.git/config': 'private',
                     'uploads/private.txt': 'private', 'maralab.sql': 'private', 'node_modules/private.js': 'private',
                     'var/library/user_2/private.txt': 'private', 'public/assets/img/models/portrait_2_secret.png': 'private',
                     'public/assets/img/models/.upload-part': 'private', 'public/assets/img/models/default.png': 'portrait',
                     'scripts/create-user.php': '<?php', 'scripts/create-user.sh': '#!/bin/bash'}
            for name, value in files.items():
                path = source / name; path.parent.mkdir(parents=True, exist_ok=True); path.write_text(value)
            env = dict(os.environ, SOURCE=str(source), DEST=str(target))
            subprocess.run(['bash', '-euo', 'pipefail', '-c', command], env=env, check=True)
            remaining = {str(p.relative_to(target)) for p in target.rglob('*') if p.is_file()}
            self.assertEqual(remaining, {'core/Example.php', 'install/schema.sql', 'config/config_example.php', 'public/assets/img/default.png',
                                          'public/assets/img/models/default.png', 'scripts/create-user.php', 'scripts/create-user.sh'})

    def test_python_and_runtime_dependencies(self):
        packages = re.search(r'^PACKAGES=\((.*?)\)', INSTALL, re.M).group(1).split()
        for package in ('python3', 'coreutils', 'iproute2', 'php-mysql', 'php-curl', 'php-mbstring', 'php-xml'):
            self.assertIn(package, packages)
        for directory in ('var/log', 'var/run', 'var/cache', 'var/tmp'):
            self.assertIn('"$DEST/' + directory + '"', INSTALL)
        self.assertIn('INSTALLED_SOURCE.txt', INSTALL)

    def test_external_only_skips_all_local_backend_actions(self):
        # Execute real selection/validation/install functions. Any backend probe fails.
        with tempfile.TemporaryDirectory() as temp:
            for name in ('php', 'curl', 'runuser', 'systemctl', 'ss', 'cmake', 'git'):
                stub = Path(temp) / name
                stub.write_text('#!/bin/sh\necho "Unexpected backend command" >&2\nexit 99\n')
                stub.chmod(0o755)
            command = 'set -euo pipefail; source "$1"; die() { echo "$*" >&2; exit 1; }; PORT=8081; collect_providers; validate_providers; install_providers; printf "RESULT:%s:%s:%s:%s\\n" "$PROVIDERS" "$DEFAULT_PROVIDER" "$OLLAMA_ACTION" "$LLAMA_ACTION"'
            result = subprocess.run(['bash', '-c', command, 'installer-test', str(ROOT / 'install/providers.sh')],
                                    input='invalid\n4\n', text=True, capture_output=True,
                                    env=dict(os.environ, PATH=temp + os.pathsep + os.environ['PATH']))
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn('RESULT:openai:openai:none:none', result.stdout)
            self.assertIn('Configure the external API URL/token', result.stdout)
            self.assertNotIn('Unexpected backend command', result.stderr)

    def test_dry_run_and_conflicts(self):
        with tempfile.TemporaryDirectory() as temp:
            stub = Path(temp) / 'ss'
            stub.write_text('#!/bin/sh\nexit "${SS_RESULT:-0}"\n'); stub.chmod(0o755)
            env = dict(os.environ, PATH=temp + os.pathsep + os.environ['PATH'])
            args = ['bash', str(ROOT / 'install/install.sh'), '--dry-run', '--dir', '/var/www/mara-fresh-unit-check', '--database', 'mara_fresh_check', '--port', '59876']
            result = subprocess.run(args, env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertIn('no changes were made', result.stdout)
            self.assertFalse(Path('/var/www/mara-fresh-unit-check').exists())
            blocked = subprocess.run(args, env=dict(env, SS_RESULT='1'), capture_output=True, text=True)
            self.assertNotEqual(blocked.returncode, 0)
            self.assertIn('Cannot inspect', blocked.stderr)
            stub.write_text('#!/bin/sh\nprintf "LISTEN fixture\\n"\n'); stub.chmod(0o755)
            used = subprocess.run(args, env=env, capture_output=True, text=True)
            self.assertNotEqual(used.returncode, 0)
            self.assertIn('already in use', used.stderr)


if __name__ == '__main__':
    unittest.main()
