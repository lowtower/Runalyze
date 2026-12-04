"""Exercise the Vite-built password reveal module in Chromium."""
import json
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

TEST_SCRIPT = """
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('registration_plainPassword');
    const control = document.querySelector('[data-password-reveal="registration_plainPassword"]');
    const unrelated = document.getElementById('unrelated');
    const assertType = (expected, label) => {
        if (input.type !== expected || unrelated.type !== 'password' || input.value !== 'fixture-password') {
            throw new Error(label + ': unexpected field state');
        }
    };
    const pointer = (target, type, button = 0) => {
        target.dispatchEvent(new PointerEvent(type, {button, isPrimary: true, bubbles: true}));
    };
    const key = (type, key) => {
        control.dispatchEvent(new KeyboardEvent(type, {key, bubbles: true, cancelable: true}));
    };

    try {
        assertType('password', 'initial state');
        pointer(control, 'pointerdown', 2);
        assertType('password', 'secondary button');
        pointer(control, 'pointerdown');
        assertType('text', 'press');
        pointer(window, 'pointerup');
        assertType('password', 'release outside');

        for (const event of ['pointerleave', 'pointercancel', 'blur']) {
            pointer(control, 'pointerdown');
            assertType('text', 'press before ' + event);
            control.dispatchEvent(new Event(event));
            assertType('password', event);
        }

        pointer(control, 'pointerdown');
        window.dispatchEvent(new Event('blur'));
        assertType('password', 'window blur');

        for (const value of [' ', 'Enter']) {
            key('keydown', value);
            assertType('text', 'keyboard press');
            key('keyup', value);
            assertType('password', 'keyboard release');
        }

        pointer(document.querySelector('[data-password-reveal="missing"]'), 'pointerdown');
        assertType('password', 'missing target');
        if (typeof window.reveal_pass !== 'undefined') {
            throw new Error('Legacy global still exposed');
        }
        document.getElementById('result').textContent = 'passed';
    } catch (error) {
        document.getElementById('result').textContent = String(error);
    }
});
"""


def main():
    browser = sys.argv[1]
    manifest = json.loads((ROOT / "public/build/entrypoints.json").read_text())
    assert manifest["isProd"] is True
    scripts = manifest["entryPoints"]["app"]["js"]
    assert scripts
    tags = "".join(
        f'<script type="module" src="{(ROOT / "public" / path.lstrip("/")).as_uri()}"></script>'
        for path in scripts
    )
    fixture = (
        '<!doctype html><meta charset="utf-8"><body>'
        '<input type="password" id="registration_plainPassword" value="fixture-password">'
        '<span role="button" tabindex="0" data-password-reveal="registration_plainPassword">Reveal</span>'
        '<input type="password" id="unrelated">'
        '<span data-password-reveal="missing">Missing target</span>'
        '<pre id="result">pending</pre>'
        + tags + '<script>' + TEST_SCRIPT + '</script>'
    )
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        page = directory / "password-reveal.html"
        page.write_text(fixture, encoding="utf-8")
        completed = subprocess.run(
            [browser, "--headless", "--disable-gpu", "--no-sandbox",
             "--allow-file-access-from-files", "--user-data-dir=" + str(directory / "profile"),
             "--dump-dom", page.as_uri()],
            capture_output=True, text=True, timeout=60, check=True
        )
        if '<pre id="result">passed</pre>' not in completed.stdout:
            raise AssertionError(completed.stdout + "\n" + completed.stderr)
    print("Vite password reveal interaction checks passed.")


if __name__ == "__main__":
    main()
