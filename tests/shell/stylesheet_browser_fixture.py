"""Run a local HTTP browser fixture with a bounded result handshake."""

import json
import subprocess
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from threading import Event, Thread
from time import monotonic
from urllib.parse import urlsplit


def run_browser_fixture(browser, directory, label, *, post_handlers=None):
    responses = []
    reports = []
    finished = Event()

    class Handler(SimpleHTTPRequestHandler):
        def send_response(self, code, message=None):
            if self.command == "GET":
                responses.append((urlsplit(self.path).path, code))
            super().send_response(code, message)

        def do_POST(self):
            handler = (post_handlers or {}).get(urlsplit(self.path).path)
            if handler is not None:
                body = self.rfile.read(int(self.headers["Content-Length"]))
                status, content_type, response = handler(self.headers, body)
                self.send_response(status)
                self.send_header("Content-Type", content_type)
                self.send_header("Content-Length", str(len(response)))
                self.end_headers()
                self.wfile.write(response)
                return
            if self.path != "/result":
                self.send_error(404)
                return
            reports.append(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
            self.send_response(204)
            self.end_headers()
            finished.set()

        def log_message(self, format, *args):
            pass

    with ThreadingHTTPServer(("127.0.0.1", 0), partial(Handler, directory=directory)) as server:
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            with (directory / "browser.log").open("w+", encoding="utf-8") as log:
                process = subprocess.Popen(
                    [browser, "--headless", "--disable-gpu", "--no-sandbox",
                     "--user-data-dir=" + str(directory / "profile"),
                     f"http://127.0.0.1:{server.server_port}/index.html"],
                    stdout=log, stderr=subprocess.STDOUT,
                )
                try:
                    deadline = monotonic() + 60
                    while not finished.wait(0.1):
                        if process.poll() is not None or monotonic() >= deadline:
                            break
                finally:
                    if process.poll() is None:
                        process.terminate()
                        try:
                            process.wait(timeout=5)
                        except subprocess.TimeoutExpired:
                            process.kill()
                            process.wait()
                if len(reports) != 1 or reports[0].get("passed") is not True:
                    log.seek(0)
                    raise AssertionError(f"{label} browser check: {reports}, responses={responses}\n{log.read()}")
        finally:
            server.shutdown()
            thread.join()

    return reports[0], responses
