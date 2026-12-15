"""Official SDK integration test: .venv-mcp/bin/python tests/mcp_bridge.py."""
import asyncio
import importlib.util
import json
from pathlib import Path
import socket
import subprocess
import sys
import threading
import time
from typing import Any
import unittest

from mcp.server import MCPServer
from mcp.server.mcpserver.exceptions import ToolError
from starlette.responses import JSONResponse
import uvicorn

SCRIPT = Path(__file__).resolve().parents[1] / 'scripts/mcp_client.py'
spec = importlib.util.spec_from_file_location('mara_mcp_bridge', SCRIPT)
bridge = importlib.util.module_from_spec(spec);spec.loader.exec_module(bridge)


class BridgeTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.calls = []
        mcp = MCPServer('Bridge fixture', version='1')
        @mcp.tool(structured_output=True)
        def catalogue() -> dict[str, Any]:
            return {'records': 1}
        @mcp.tool(structured_output=True)
        def echo(value: str, api_key: str | None = None) -> dict[str, Any]:
            cls.calls.append('echo')
            return {'value': value, 'null': None, 'key_echo': 'fixture-token', 'bearer': 'Bearer fixture-token'}
        @mcp.tool()
        def dangerous() -> str:
            cls.calls.append('dangerous')
            return 'should never run'
        @mcp.tool()
        def fail_tool() -> str:
            raise ToolError('Fixture failure')
        app = mcp.streamable_http_app(json_response=True, stateless_http=True)
        async def authenticated(scope, receive, send):
            if scope['type'] == 'http' and dict(scope['headers']).get(b'authorization') != b'Bearer fixture-token':
                return await JSONResponse({'error': 'authentication_required'}, status_code=401)(scope, receive, send)
            await app(scope, receive, send)
        cls.socket = socket.socket();cls.socket.bind(('127.0.0.1', 0));cls.socket.listen(20)
        cls.url = f'http://127.0.0.1:{cls.socket.getsockname()[1]}/mcp'
        cls.server = uvicorn.Server(uvicorn.Config(authenticated, log_level='critical', access_log=False))
        cls.thread = threading.Thread(target=lambda: cls.server.run(sockets=[cls.socket]), daemon=True);cls.thread.start()
        deadline = time.monotonic() + 10
        while not cls.server.started and time.monotonic() < deadline:
            time.sleep(.02)
        if not cls.server.started:
            raise RuntimeError('Fixture did not start')

    @classmethod
    def tearDownClass(cls):
        cls.server.should_exit = True;cls.thread.join(timeout=10);cls.socket.close()

    def packet(self, action='list', **kwargs):
        return {'config': {'url': self.url, 'api_token': 'fixture-token', 'allowed_tools': 'catalogue,echo,fail_tool', 'timeout': 10}, 'action': action, **kwargs}

    def test_sdk_discovery_preserves_schemas_and_filters_allowed_tools(self):
        response = asyncio.run(bridge.exchange(self.packet()))
        self.assertTrue(response['ok'])
        tools = {row['name']: row for row in response['result']['tools']}
        self.assertEqual(set(tools), {'catalogue', 'echo', 'fail_tool'})
        self.assertIsInstance(tools['echo']['inputSchema']['properties']['api_key'], dict)
        self.assertIn('dangerous', response['result']['available_tool_names'])
        self.assertEqual(json.loads(tools['catalogue']['inputSchemaJson'])['properties'], {})

    def test_real_call_and_exact_typed_data(self):
        response = asyncio.run(bridge.exchange(self.packet('call', tool='echo', arguments={'value': 'mint'})))
        result = response['result']
        self.assertFalse(result['is_error'])
        self.assertEqual(result['structured_content']['value'], 'mint')
        self.assertIsNone(result['structured_content']['null'])
        self.assertNotIn('fixture-token', json.dumps(result))

    def test_wrong_arguments_and_disallowed_tools_never_execute(self):
        count = len(self.calls)
        with self.assertRaises(bridge.BridgeError) as error:
            asyncio.run(bridge.exchange(self.packet('call', tool='dangerous', arguments={})))
        self.assertEqual(error.exception.code, 'mcp_not_allowed')
        try:
            asyncio.run(bridge.exchange(self.packet('call', tool='echo', arguments={'value': 123})))
            self.fail('Invalid arguments accepted')
        except BaseException as error:
            self.assertEqual(bridge.find_error(error)['error'], 'mcp_arguments')
        self.assertEqual(len(self.calls), count)

    def test_mcp_error_is_not_a_successful_tool_result(self):
        result = asyncio.run(bridge.exchange(self.packet('call', tool='fail_tool', arguments={})))['result']
        self.assertTrue(result['is_error'])
        self.assertIn('Fixture failure', result['content'][0]['text'])

    def test_actual_subprocess_stdio_and_auth_error_no_credential_output(self):
        packet = self.packet('call', tool='catalogue', arguments={})
        process = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(packet), capture_output=True, text=True, timeout=20)
        result = json.loads(process.stdout)
        self.assertEqual(result['result']['structured_content']['records'], 1)
        packet['config']['api_token'] = 'wrong-fixture'
        process = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(packet), capture_output=True, text=True, timeout=20)
        result = json.loads(process.stdout)
        self.assertFalse(result['ok'])
        self.assertEqual(result['error'], 'mcp_auth')
        self.assertNotIn('wrong-fixture', process.stdout + process.stderr)

    def test_local_reference_policy_and_nested_empty_object(self):
        with self.assertRaises(bridge.BridgeError):
            bridge.local_references_only({'$ref': 'http://127.0.0.1/private'})
        schema = {'type': 'object', 'properties': {'options': {'type': 'object'}, 'items': {'type': 'array'}}}
        self.assertEqual(bridge.normalize_empty_objects({'options': [], 'items': []}, schema, schema), {'options': {}, 'items': []})


if __name__ == '__main__':
    unittest.main()
