"""Linux desktop: reads stay responsive while a slow mutation holds the write lock."""
import concurrent.futures, json, os, pathlib, signal, socket, subprocess, tempfile, time, urllib.request, urllib.error, urllib.parse, secrets, hashlib
root = pathlib.Path(__file__).resolve().parents[2]
package = (root / 'dist/git-gui-nix').resolve() / 'libexec/git-gui'
with tempfile.TemporaryDirectory(prefix='gg-desktop-concurrency-') as temp:
    directory = pathlib.Path(temp)
    marker = directory / 'started'
    binary = directory / 'zenity'
    binary.write_text('#!/bin/sh\ntouch "$GG_TEST_MARKER"\nsleep 3\nprintf "%s\\n" "$GG_TEST_FOLDER"\n')
    binary.chmod(448)
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    session_token = secrets.token_hex(16)
    lock_path = pathlib.Path(tempfile.gettempdir()) / ('git-gui-desktop-' + hashlib.sha256(session_token.encode()).hexdigest() + '.lock')
    env = os.environ.copy()
    env.update(PATH=str(directory) + ':' + env.get('PATH', ''), DISPLAY=':test', PHP_INI_SCAN_DIR='', GIT_GUI_DESKTOP_TOKEN=session_token, GG_TEST_MARKER=str(marker), GG_TEST_FOLDER=temp, GIT_GUI_ALLOWED_ROOTS=temp)
    env['PHP_CLI_SERVER_WORKERS'] = '2'
    php = subprocess.Popen([str(package / 'runtime/php'), '-c', str(package / 'runtime/php.ini'), '-S', f'127.0.0.1:{port}', '-t', str(root / 'frontend/public'), str(root / 'desktop/router.php')], cwd=root, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
    base = f'http://127.0.0.1:{port}'

    def request(path, write=False, token=session_token, body=None):
        request = urllib.request.Request(base + path, data=body or b'{}' if write else None, headers={'X-Git-Gui-Desktop': token, 'Content-Type': 'application/json', 'Origin': base})
        try:
            with urllib.request.urlopen(request, timeout=8) as response:
                return (response.status, response.read().decode())
        except urllib.error.HTTPError as error:
            return (error.code, error.read().decode())
    try:
        for attempt in range(100):
            try:
                if request('/desktop-ready')[0] == 204:
                    break
            except OSError:
                pass
            time.sleep(0.03)
        with concurrent.futures.ThreadPoolExecutor() as pool:
            first = pool.submit(request, '/api/pick-folder', True)
            for attempt in range(100):
                if marker.exists():
                    break
                if first.done():
                    raise RuntimeError('Slow test did not start: ' + str(first.result()))
                time.sleep(0.02)
            assert marker.exists(), 'Slow operation did not start'
            start = time.monotonic()
            read = request('/api/check?cwd=' + urllib.parse.quote(temp))
            elapsed = time.monotonic() - start
            print(json.dumps({'workers': env.get('PHP_CLI_SERVER_WORKERS', '1'), 'readStatus': read[0], 'readWaitSeconds': round(elapsed, 3)}), flush=True)
            assert read[0] == 200, read
            assert elapsed < 1, 'Read request blocked by slow operation'
            assert not first.done(), 'Slow operation must still be running'
            rejected = request('/api/pick-folder', True)
            assert rejected[0] == 409, rejected
            assert request('/api/pick-folder', True, token='invalid')[0] == 403
            print('PASS: reads remain responsive, concurrent writes return 409, invalid token returns 403', flush=True)
            status, body = first.result()
            assert status == 200, (status, body)
            assert json.loads(body)['folder'] == temp
            for attempt in range(2):
                assert request('/api/pick-folder', True, body=b'{"start":42}')[0] == 400, 'Error request leaked the mutation lock'
            assert lock_path.stat().st_mode & 511 == 384
            print('PASS: failed requests release the lock and lock permissions are private', flush=True)
    finally:
        os.killpg(php.pid, signal.SIGTERM)
        try:
            php.wait(timeout=2)
        except subprocess.TimeoutExpired:
            os.killpg(php.pid, signal.SIGKILL)
            php.wait()
        lock_path.unlink(missing_ok=True)
