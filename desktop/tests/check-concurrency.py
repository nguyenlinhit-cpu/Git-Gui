"""Linux desktop: read-only POST requests remain usable while a write is running."""
import concurrent.futures
import fcntl
import hashlib
import json
import os
from pathlib import Path
import secrets
import signal
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

root = Path(__file__).resolve().parents[2]
package = (root / 'dist/git-gui-nix').resolve() / 'libexec/git-gui'
with tempfile.TemporaryDirectory(prefix='gg-desktop-concurrency-') as temp:
    directory = Path(temp)
    marker = directory / 'started'
    picker = directory / 'zenity'
    picker.write_text('#!/bin/sh\ntouch "$GG_TEST_MARKER"\nsleep 3\nprintf "%s\\n" "$GG_TEST_FOLDER"\n')
    picker.chmod(0o700)
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    token = secrets.token_hex(16)
    lock_path = Path(tempfile.gettempdir()) / ('git-gui-desktop-' + hashlib.sha256(token.encode()).hexdigest() + '.lock')
    env = os.environ.copy()
    env.update(PATH=temp + ':' + env.get('PATH', ''), DISPLAY=':test', PHP_INI_SCAN_DIR='',
               GIT_GUI_DESKTOP_TOKEN=token, GG_TEST_MARKER=str(marker), GG_TEST_FOLDER=temp,
               GIT_GUI_ALLOWED_ROOTS=temp, PHP_CLI_SERVER_WORKERS='2')
    php = subprocess.Popen([
        str(package / 'runtime/php'), '-c', str(package / 'runtime/php.ini'),
        '-S', f'127.0.0.1:{port}', '-t', str(root / 'frontend/public'), str(root / 'desktop/router.php'),
    ], cwd=root, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
    base = f'http://127.0.0.1:{port}'

    def request(path, body=None, session_token=token):
        payload = None if body is None else json.dumps(body).encode()
        query = urllib.request.Request(base + path, data=payload, headers={
            'X-Git-Gui-Desktop': session_token, 'Content-Type': 'application/json', 'Origin': base,
        })
        try:
            with urllib.request.urlopen(query, timeout=8) as response:
                return response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode()

    try:
        for attempt in range(100):
            try:
                if request('/desktop-ready')[0] == 204:
                    break
            except OSError:
                pass
            time.sleep(0.03)
        with lock_path.open('a+') as held_lock:
            lock_path.chmod(0o600)
            fcntl.flock(held_lock, fcntl.LOCK_EX)
            with concurrent.futures.ThreadPoolExecutor() as pool:
                selection = pool.submit(request, '/api/pick-folder', {})
                for attempt in range(100):
                    if marker.exists():
                        break
                    if selection.done():
                        raise AssertionError('Folder picker was blocked: ' + str(selection.result()))
                    time.sleep(0.02)
                assert marker.exists(), 'Folder picker did not start'
                started = time.monotonic()
                assert request('/api/check?cwd=' + urllib.parse.quote(temp))[0] == 200
                assert time.monotonic() - started < 1, 'Reads wait for another request'
                assert not selection.done(), 'Folder picker must still be running'
                for path in ['/api/github/push-preview', '/api/analysis/analyze',
                             '/api/analysis/export', '/api/github/issues/preview']:
                    status, _ = request(path, {'cwd': temp})
                    assert status == 400, (path, status)
                assert request('/api/add', {'cwd': temp, 'all': True})[0] == 409
                assert request('/api/github/push-preview', {}, session_token='invalid')[0] == 403
                status, body = selection.result()
                assert status == 200 and json.loads(body)['folder'] == temp
                print('PASS: read-only POSTs and folder selection bypass busy writes; writes remain blocked; token checks remain', flush=True)
        for attempt in range(2):
            assert request('/api/add', {'cwd': temp, 'all': True})[0] == 400, 'Failed request leaked the write lock'
        assert lock_path.stat().st_mode & 0o777 == 0o600
        print('PASS: errors release the write lock and lock permissions are private', flush=True)
    finally:
        os.killpg(php.pid, signal.SIGTERM)
        try:
            php.wait(timeout=2)
        except subprocess.TimeoutExpired:
            os.killpg(php.pid, signal.SIGKILL)
            php.wait()
        lock_path.unlink(missing_ok=True)
