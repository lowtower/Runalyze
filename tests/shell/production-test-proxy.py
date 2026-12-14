"""Minimal TLS reverse proxy for the isolated production smoke test only."""

import http.client
import ssl
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer


class Proxy(BaseHTTPRequestHandler):
    def forward(self):
        # Allow only the browser headers required for the smoke test.
        # In particular, never forward client-supplied forwarding headers.
        headers = {
            name: value
            for name, value in self.headers.items()
            if name.lower() in {
                "host", "cookie", "content-type", "origin", "referer",
                "sec-fetch-site", "accept", "user-agent",
            }
        }
        headers.update({
            "X-Forwarded-For": self.client_address[0],
            "X-Forwarded-Proto": "https",
            "X-Forwarded-Port": "443",
        })

        length = int(self.headers.get("Content-Length", "0"))
        body = self.rfile.read(length) if length else None
        connection = http.client.HTTPConnection("app", 80, timeout=20)
        try:
            connection.request(self.command, self.path, body, headers)
            response = connection.getresponse()
            content = response.read()
            self.send_response(response.status)
            for name, value in response.getheaders():
                if name.lower() not in {
                    "connection", "transfer-encoding", "content-length",
                    "keep-alive", "server", "date",
                }:
                    self.send_header(name, value)
            self.send_header("Content-Length", str(len(content)))
            self.end_headers()
            self.wfile.write(content)
        finally:
            connection.close()

    do_GET = forward
    do_POST = forward


server = ThreadingHTTPServer(("0.0.0.0", 8443), Proxy)
context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
# Negotiate TLS 1.2 or newer only; PROTOCOL_TLS_SERVER alone would still
# accept pre-1.2 handshakes depending on the OpenSSL build.
context.minimum_version = ssl.TLSVersion.TLSv1_2
context.load_cert_chain("/tls/cert.pem", "/tls/key.pem")
server.socket = context.wrap_socket(server.socket, server_side=True)
server.serve_forever()
