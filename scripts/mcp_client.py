#!/usr/bin/env python3
"""Private stdin/stdout bridge to the official MCP SDK; no shell/stdio servers or OAuth flow."""
import asyncio
import json
import logging
import re
import sys
from urllib.parse import urlsplit, quote

MAX_OUTPUT = 256000


class BridgeError(Exception):
    def __init__(self, code):
        self.code = code


def configuration(packet):
    config = packet.get('config')
    if not isinstance(config, dict):
        raise BridgeError('mcp_config')
    url = config.get('url', '')
    if not isinstance(url, str) or len(url) > 2048 or any(ord(c) < 33 for c in url):
        raise BridgeError('mcp_url')
    try:
        parsed = urlsplit(url)
        port = parsed.port
    except ValueError:
        raise BridgeError('mcp_url') from None
    if not parsed.hostname or parsed.username or parsed.password or parsed.query or parsed.fragment or parsed.scheme not in {'http', 'https'}:
        raise BridgeError('mcp_url')
    if parsed.scheme == 'http' and parsed.hostname not in {'127.0.0.1', 'localhost', '::1'}:
        raise BridgeError('mcp_https')
    token = config.get('api_token', '')
    if not isinstance(token, str) or len(token) > 8000 or any(ord(c) < 32 or ord(c) == 127 for c in token):
        raise BridgeError('mcp_config')
    timeout = config.get('timeout', 30)
    if type(timeout) is not int or not 1 <= timeout <= 120:
        raise BridgeError('mcp_config')
    allowed = config.get('allowed_tools', '')
    if not isinstance(allowed, str):
        raise BridgeError('mcp_config')
    allowed = list(dict.fromkeys(name.strip() for name in allowed.split(',') if name.strip()))
    if len(allowed) > 20 or any(not re.fullmatch(r'[A-Za-z0-9_.-]{1,128}', name) for name in allowed):
        raise BridgeError('mcp_config')
    return url, token, timeout, allowed


def local_references_only(value):
    if isinstance(value, dict):
        for key, item in value.items():
            if key in {'$ref', '$dynamicRef'} and (not isinstance(item, str) or not item.startswith('#')):
                raise BridgeError('mcp_schema')
            local_references_only(item)
    elif isinstance(value, list):
        for item in value:
            local_references_only(item)


def normalize_empty_objects(value, schema, root, depth=0):
    if depth > 64:
        raise BridgeError('mcp_arguments')
    ref = schema.get('$ref') if isinstance(schema, dict) else None
    if isinstance(ref, str) and ref.startswith('#/'):
        try:
            target = root
            for key in ref[2:].split('/'):
                target = target[key.replace('~1', '/').replace('~0', '~')]
            return normalize_empty_objects(value, target, root, depth + 1)
        except (KeyError, TypeError):
            raise BridgeError('mcp_schema') from None
    if not isinstance(schema, dict):
        return value
    # PHP associative decoding loses the distinction for a nested empty object.
    # Repair only where the schema explicitly requires an object, never guess values.
    if value == [] and schema.get('type') == 'object':
        value = {}
    if isinstance(value, dict):
        return {key: normalize_empty_objects(item, schema.get('properties', {}).get(key, schema.get('additionalProperties', {})), root, depth + 1) for key, item in value.items()}
    if isinstance(value, list):
        return [normalize_empty_objects(item, schema.get('items', {}), root, depth + 1) for item in value]
    return value


def scrub(value, token, redact_keys=True):
    if isinstance(value, dict):
        return {key: '[REDACTED]' if redact_keys and re.search(r'password|secret|authorization|cookie|api[_-]?key|access[_-]?token|securitytoken|^token$', key, re.I) else scrub(item, token, redact_keys) for key, item in value.items()}
    if isinstance(value, list):
        return [scrub(item, token, redact_keys) for item in value]
    if isinstance(value, str):
        if token:
            value = value.replace(token, '[REDACTED]').replace(quote(token, safe=''), '[REDACTED]').replace(json.dumps(token)[1:-1], '[REDACTED]')
        value = re.sub(r'([?&](?:token|key|api_key|password|access_token)=)[^&\s"<>]+', r'\1[REDACTED]', value, flags=re.I)
        return re.sub(r'\bBearer\s+[^\s"<>]+', 'Bearer [REDACTED]', value, flags=re.I)
    return value


async def exchange(packet):
    url, token, timeout, allowed = configuration(packet)
    action = packet.get('action')
    if action not in {'list', 'call'}:
        raise BridgeError('mcp_config')
    name = packet.get('tool')
    arguments = packet.get('arguments', {})
    if action == 'call' and (not isinstance(name, str) or name not in allowed or not isinstance(arguments, dict)):
        raise BridgeError('mcp_not_allowed')
    import httpx2
    from mcp import ClientSession
    from mcp.types import PaginatedRequestParams
    from mcp.client.streamable_http import streamable_http_client
    from jsonschema.validators import validator_for
    headers = {'Authorization': 'Bearer ' + token} if token else {}
    async def check_response(response):
        if response.status_code in {401, 403}:
            raise BridgeError('mcp_auth')
        if response.status_code == 429:
            raise BridgeError('mcp_rate_limit')
    async with httpx2.AsyncClient(headers=headers, trust_env=False, follow_redirects=False, event_hooks={'response': [check_response]}, timeout=httpx2.Timeout(timeout, connect=min(timeout, 10))) as http:
        async with streamable_http_client(url, http_client=http) as streams:
            async with ClientSession(streams[0], streams[1], read_timeout_seconds=timeout) as session:
                info = await session.initialize()
                tools, cursor = [], None
                for _ in range(10):
                    page = await session.list_tools(params=PaginatedRequestParams(cursor=cursor) if cursor else None)
                    tools.extend(page.tools)
                    if len(tools) > 200:
                        raise BridgeError('mcp_catalog_limit')
                    cursor = page.next_cursor
                    if not cursor:
                        break
                else:
                    raise BridgeError('mcp_catalog_limit')
                available = {tool.name: tool for tool in tools}
                server = {'name': info.server_info.name, 'version': info.server_info.version}
                if action == 'list':
                    public = []
                    for tool in tools:
                        if tool.name not in allowed:
                            continue
                        schema = tool.input_schema
                        if not isinstance(schema, dict) or schema.get('type') != 'object' or len(json.dumps(schema)) > 24000:
                            raise BridgeError('mcp_schema')
                        local_references_only(schema)
                        validator_for(schema).check_schema(schema)
                        public.append({'name': tool.name, 'description': (tool.description or '')[:2000], 'inputSchema': schema, 'inputSchemaJson': json.dumps(schema, ensure_ascii=False)})
                    return scrub({'ok': True, 'result': {'server': server, 'tools': public, 'available_tool_names': sorted(available), 'missing_allowed_tools': [item for item in allowed if item not in available]}}, token, redact_keys=False)
                if name not in available:
                    raise BridgeError('mcp_not_available')
                schema = available[name].input_schema
                local_references_only(schema)
                arguments = normalize_empty_objects(arguments, schema, schema)
                validator = validator_for(schema)
                validator.check_schema(schema)
                if not validator(schema).is_valid(arguments):
                    raise BridgeError('mcp_arguments')
                result = await session.call_tool(name, arguments)
                return scrub({'ok': True, 'result': {'server': server, 'tool': name, 'structured_content': result.structured_content,
                              'content': [item.model_dump(mode='json', by_alias=True, exclude_none=True) for item in result.content], 'is_error': result.is_error}}, token)


def find_error(error):
    if isinstance(error, BridgeError):
        return {'ok': False, 'error': error.code}
    if isinstance(error, ImportError):
        return {'ok': False, 'error': 'mcp_sdk'}
    if isinstance(error, TimeoutError) or type(error).__name__ in {'ReadTimeout', 'ConnectTimeout'}:
        return {'ok': False, 'error': 'mcp_timeout'}
    for child in getattr(error, 'exceptions', []):
        found = find_error(child)
        if found.get('error') != 'mcp_connection':
            return found
    response = getattr(error, 'response', None)
    status = getattr(response, 'status_code', None)
    if status in {401, 403}:
        return {'ok': False, 'error': 'mcp_auth'}
    return {'ok': False, 'error': 'mcp_connection'}


def main():
    logging.disable(logging.CRITICAL)
    try:
        raw = sys.stdin.buffer.read(256001)
        if len(raw) > 256000:
            raise BridgeError('mcp_arguments')
        packet = json.loads(raw)
        if not isinstance(packet, dict):
            raise BridgeError('mcp_config')
        # Whole request deadline, including connection, discovery and the tool call.
        timeout = packet.get('config', {}).get('timeout', 30)
        if type(timeout) is not int or not 1 <= timeout <= 120:
            raise BridgeError('mcp_config')
        response = asyncio.run(asyncio.wait_for(exchange(packet), timeout=timeout))
    except BaseException as error:
        response = find_error(error)
    encoded = json.dumps(response, ensure_ascii=False, allow_nan=False)
    if len(encoded.encode()) > MAX_OUTPUT:
        encoded = json.dumps({'ok': False, 'error': 'mcp_response_limit'})
    sys.stdout.write(encoded)


if __name__ == '__main__':
    main()
