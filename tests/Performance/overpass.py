"""Exercise the real HTTP transport against a loopback-only Overpass fixture."""

import subprocess
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path


requests = []


class Overpass(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, *args):
        pass

    def do_POST(self):
        payload = self.rfile.read(int(self.headers["Content-Length"]))
        requests.append((self.client_address, self.path, payload))
        status = 503 if len(requests) == 1 else 307 if self.path == "/api" else 200
        body = payload.removeprefix(b"data=") if status == 200 else b""
        self.send_response(status)
        if status == 307:
            self.send_header("Location", "/result")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)


with ThreadingHTTPServer(("127.0.0.1", 0), Overpass) as server:
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    try:
        subprocess.run(
            ["php", str(Path(__file__).with_suffix(".php")), str(server.server_port)],
            check=True,
            timeout=30,
        )
    finally:
        server.shutdown()
        thread.join()

expected = [
    ("/api", b"data=first"),
    ("/api", b"data=first"),
    ("/result", b"data=first"),
    ("/api", b"data=second"),
    ("/result", b"data=second"),
]
if [(path, body) for _, path, body in requests] != expected:
    raise RuntimeError(f"Unexpected POST sequence: {requests!r}")
connections = len({address for address, _, _ in requests})
print(f"Runalyze measurement overpass requests={len(requests)} connections={connections}")
