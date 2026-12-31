"""Exercise local Git, Machine and Analysis in Firefox with a disposable repository.

Run from the repository root: PHP_EXECUTABLE=/path/to/php python3 frontend/tests/browser/check-workspace.py
Requires Firefox with Marionette; uses only Python's standard library.
"""
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[3]


def free_port():
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        return probe.getsockname()[1]


def wait_for_server(port, process):
    for _ in range(100):
        if process.poll() is not None:
            raise RuntimeError(f'Test server exited with status {process.returncode}')
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=0.2):
                return
        except OSError:
            time.sleep(0.05)
    raise RuntimeError(f'Test server did not open port {port}')


class Browser:
    def __init__(self, port):
        self.socket = socket.create_connection(('127.0.0.1', port), timeout=120)
        self.sequence = 0
        self.receive()

    def receive(self):
        size = b''
        while True:
            byte = self.socket.recv(1)
            if not byte:
                raise RuntimeError('Firefox closed the Marionette connection')
            if byte == b':':
                break
            size += byte
        data = b''
        while len(data) < int(size):
            chunk = self.socket.recv(int(size) - len(data))
            if not chunk:
                raise RuntimeError('Firefox returned an incomplete response')
            data += chunk
        return json.loads(data)

    def command(self, name, arguments=None):
        self.sequence += 1
        data = json.dumps([0, self.sequence, name, arguments or {}]).encode()
        self.socket.sendall(str(len(data)).encode() + b':' + data)
        response = self.receive()
        if response[2]:
            raise RuntimeError(f'{name}: {response[2]}')
        return response[3]

    def evaluate(self, source):
        return self.command('WebDriver:ExecuteScript', {
            'script': 'return window.eval(' + json.dumps(source) + ');',
            'args': [], 'sandbox': None, 'newSandbox': False,
        })['value']


SCENARIO = r'''(async () => {
    const check = (ok, message) => { if (!ok) throw Error(message); };
    const wait = async predicate => {
        for (let i = 0; i < 400; i++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 25));
        }
        throw Error('Timed out: ' + predicate.toString());
    };
    const errors = [];
    window.addEventListener('error', event => errors.push(event.message));
    window.addEventListener('unhandledrejection', event => errors.push(String(event.reason)));
    $('cwd').value = FIXTURE;
    await loadCheck();
    check(!$('not-repo-card').hidden, 'Uninitialized directory should show init');
    $('init-add').checked = true;
    $('init').click();
    await wait(() => repoCwd === FIXTURE && !$('init').disabled);
    await loadIdentity();
    await loadCommitState();
    check(stagedCount === 3 && identityReady, 'Init must stage all fixture files');
    $('commit-message').value = 'Initial browser fixture';
    updateCommitButton();
    check(!$('commit').disabled, 'Commit should be enabled');
    $('commit').click();
    await wait(() => !$('commit-message').value && $('commit-result').textContent.startsWith('Đã commit'));
    const initial = (await api('/api/log?' + new URLSearchParams({cwd: FIXTURE}))).commits[0].hash;
    await loadExplorerList();
    check(document.querySelectorAll('#explorer-tree img').length > 0, 'Explorer icons missing');
    $('code-file').value = 'main.js';
    await loadCode();
    $('code-edit-btn').click();
    const changed = 'export const value = 2;\n';
    $('code-editor').value = changed;
    $('code-editor').dispatchEvent(new Event('input'));
    $('code-save-btn').click();
    await wait(() => !codeSaving && !codeEditing);
    check($('code-error').hidden, 'Save failed');
    check((await api('/api/explorer?' + new URLSearchParams({cwd: FIXTURE, file: 'main.js'}))).code === changed,
        'Editor content was not saved');
    switchMainTab('diff');
    $('diff-mode').value = 'worktree';
    await loadDiff();
    check($('diff-error').hidden && document.querySelector('#diff-output .diff-file'), 'Local diff missing');
    await api('/api/add', {cwd: FIXTURE, all: true});
    await loadCommitState();
    $('commit-message').value = 'Edit through browser'; updateCommitButton(); $('commit').click();
    await wait(() => !$('commit-message').value && stagedCount === 0);
    await loadLog(true);
    check(historyCommits.length === 2, 'History should contain both commits');
    const blame = await api('/api/blame?' + new URLSearchParams({cwd: FIXTURE, file: 'main.js'}));
    check(blame.lines.length > 0, 'Blame did not return authors');
    switchMainTab('restore');
    $('restore-scope').value = 'file'; $('restore-file').value = 'main.js'; $('restore-hash').value = initial;
    $('restore-form').requestSubmit();
    check($('restore-dialog').open, 'Restore confirmation did not open');
    $('rd-cancel').click();
    check(!$('restore-dialog').open && pendingRestore === null, 'Restore cancellation failed');
    $('restore-form').requestSubmit(); $('rd-confirm').click();
    await wait(() => !$('restore-dialog').open && !$('rd-confirm').disabled);
    check($('restore-error').hidden, 'Restore failed');
    check((await api('/api/explorer?' + new URLSearchParams({cwd: FIXTURE, file: 'main.js'}))).code.includes('value = 1'),
        'Restore did not recover the original file');
    await openWebBrowser(FIXTURE);
    check($('browser').open && $('browse-list').children.length > 0, 'Machine directory browser failed');
    $('browse-close').click();
    switchSideTab('analysis');
    const frame = $('analysis-frame');
    await wait(() => Number(frame.contentDocument?.getElementById('statFiles')?.textContent) === 3);
    const doc = frame.contentDocument;
    check(doc.querySelector('canvas').width > 0, 'Analysis canvas did not initialize');
    const row = doc.querySelector('[data-node-id]');
    check(row, 'Analysis Explorer did not render'); row.click();
    await new Promise(resolve => setTimeout(resolve, 100));
    doc.getElementById('btnFit').click(); doc.getElementById('btnCloseInsp').click();
    const files = [{path: 'main.js', content: changed, size: changed.length, isBinary: false}];
    const bundle = await api('/api/analysis/export', {projectName: 'Browser export', files});
    check(bundle.singleHtml.includes('ConstellationGraph') && bundle.files['diagram.js'], 'Offline export missing');
    const offline = document.createElement('iframe');
    document.body.appendChild(offline); offline.srcdoc = bundle.singleHtml;
    await wait(() => Number(offline.contentDocument?.getElementById('statFiles')?.textContent) === 1
        && offline.contentDocument?.querySelector('[data-node-id]'));
    offline.contentDocument.querySelector('[data-node-id="file:main.js"]').click();
    await wait(() => offline.contentDocument.getElementById('inspector').classList.contains('visible'));
    check(!offline.contentWindow.document.querySelector('script[src]'), 'Offline export still needs external JS');
    offline.remove();
    check(errors.length === 0, errors.join('\n'));
    return {ok: true, commits: 2, files: 3, edited: true, restored: true, directoryBrowser: true,
        analysis: true, offlineExport: true};
})()'''


def main():
    with tempfile.TemporaryDirectory(prefix='git-gui-workspace-browser-') as temp:
        work = Path(temp)
        fixture = work / 'repository'
        fixture.mkdir()
        (fixture / 'README.md').write_text('# Browser fixture\n')
        (fixture / 'main.js').write_text('export const value = 1;\n')
        (fixture / 'index.html').write_text('<script type="module" src="main.js"></script>\n')
        config = work / 'gitconfig'
        config.write_text('[user]\n name = Browser Test\n email = browser@example.invalid\n')
        env = dict(os.environ, GIT_CONFIG_GLOBAL=str(config), GIT_CONFIG_NOSYSTEM='1',
                   GIT_GUI_ALLOWED_ROOTS=temp, XDG_CONFIG_HOME=str(work / 'config'),
                   GH_CONFIG_DIR=str(work / 'gh'))
        port, driver_port = free_port(), free_port()
        profile = work / 'firefox'
        profile.mkdir()
        (profile / 'user.js').write_text(f'user_pref("marionette.port", {driver_port});\n')
        processes = []
        with (work / 'server.log').open('w') as log:
            try:
                server = subprocess.Popen([env.get('PHP_EXECUTABLE', 'php'), '-S', f'127.0.0.1:{port}',
                    '-t', 'frontend/public', 'backend/router.php'], cwd=ROOT, env=env, stdout=log, stderr=log)
                processes.append(server)
                firefox = subprocess.Popen(['firefox', '--headless', '--no-remote', '--profile', str(profile),
                    '--marionette', 'about:blank'], env=env, stdout=log, stderr=log)
                processes.append(firefox)
                wait_for_server(port, server)
                wait_for_server(driver_port, firefox)
                client = Browser(driver_port)
                client.command('WebDriver:NewSession', {'capabilities': {'alwaysMatch': {'timeouts': {'script': 120000}}}})
                client.command('WebDriver:Navigate', {'url': f'http://127.0.0.1:{port}/'})
                result = client.evaluate(SCENARIO.replace('FIXTURE', json.dumps(str(fixture))))
                assert result['ok'], result
                assert (fixture / 'main.js').read_text() == 'export const value = 1;\n'
                print('PASS:', json.dumps(result))
                client.command('WebDriver:DeleteSession')
                client.socket.close()
            finally:
                for process in reversed(processes):
                    process.terminate()
                    try:
                        process.wait(timeout=5)
                    except subprocess.TimeoutExpired:
                        process.kill()
                        process.wait()


if __name__ == '__main__':
    main()
