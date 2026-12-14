#!/usr/bin/env python3
"""Exercise the documented edge policy on loopback; no live wiki or credentials."""
import concurrent.futures
import contextlib
import http.client
import http.server
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import threading
import time

ROOT=Path(__file__).resolve().parents[1]
OAUTH="/lib/plugins/mcpoauth/oauth.php"
MCP="/lib/plugins/mcpoauth/mcp.php"
NATIVE="/lib/plugins/mcp/mcp.php"

class Backend(http.server.BaseHTTPRequestHandler):
    def log_message(self,*_):
        pass
    def do_GET(self):
        self.respond()
    def do_POST(self):
        self.respond()
    def respond(self):
        body=self.rfile.read(int(self.headers.get("Content-Length","0")))
        code=401 if self.path==MCP and self.headers.get("Authorization")!="Bearer fixture" else 200
        self.send_response(code)
        self.send_header("Content-Length",str(len(body)))
        self.end_headers()
        self.wfile.write(body)

def main():
    nginx=os.environ["MCP_FIXTURE_NGINX"]
    with tempfile.TemporaryDirectory(prefix="mcpoauth-rate-") as work, contextlib.ExitStack() as stack:
        root=Path(work)
        backend=stack.enter_context(http.server.ThreadingHTTPServer(("127.0.0.1",0),Backend))
        thread=threading.Thread(target=backend.serve_forever,daemon=True)
        thread.start()
        stack.callback(backend.shutdown)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0))
            port=sock.getsockname()[1]
        conf=root/"nginx.conf"
        conf.write_text(f"""worker_processes 1;
pid {root}/nginx.pid;
error_log stderr crit;
events {{ worker_connections 256; }}
http {{
    access_log off;
    client_body_temp_path {root}/client;
    proxy_temp_path {root}/proxy;
    fastcgi_temp_path {root}/fastcgi;
    uwsgi_temp_path {root}/uwsgi;
    scgi_temp_path {root}/scgi;
    include {ROOT}/docs/examples/nginx-rate-http.conf;
    server {{
        listen 127.0.0.1:{port};
        include {ROOT}/docs/examples/nginx-rate-server.conf;
        location / {{ proxy_pass http://127.0.0.1:{backend.server_port}; }}
    }}
}}
""")
        subprocess.run([nginx,"-t","-p",work+"/","-c",str(conf)],check=True)
        proc=subprocess.Popen([nginx,"-p",work+"/","-c",str(conf),"-g","daemon off;"])
        def stop():
            if proc.poll() is None:
                proc.terminate()
                try:proc.wait(timeout=5)
                except subprocess.TimeoutExpired:proc.kill();proc.wait()
        stack.callback(stop)
        def request(path,body=None,headers=None):
            conn=http.client.HTTPConnection("127.0.0.1",port,timeout=10)
            try:
                conn.request("GET" if body is None else "POST",path,body=body,headers=headers or {})
                r=conn.getresponse()
                return r.status,dict(r.getheaders()),r.read()
            finally:conn.close()
        for _ in range(50):
            try:
                if request(NATIVE)[0]==200:break
            except OSError:time.sleep(.05)
        else:raise AssertionError("edge fixture not ready")
        # No auth bypass; ordinary bodies are forwarded unchanged.
        assert request(MCP,b"{}")[0]==401
        assert request(MCP,b"fixture",{"Authorization":"Bearer fixture"})[2]==b"fixture"
        assert request(OAUTH+"?action=authorize")[0]==200
        assert request(OAUTH+"?action=token",b"fixture")[2]==b"fixture"
        def flood(path,n):
            with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
                results=list(pool.map(lambda i:request(path,b"fixture",{"Authorization":"Bearer fixture",
                    "X-Forwarded-For":"192.0.2."+str(i%250+1)}),range(n)))
            assert any(r[0]==200 for r in results), "no admitted burst"
            rejected=[r for r in results if r[0]==429]
            assert rejected, "limit not enforced"
            assert all(r[1].get("Retry-After")=="1" and r[1].get("Cache-Control")=="no-store" and
                       r[2]==b'{"error":"temporarily_unavailable"}' for r in rejected)
        flood(OAUTH+"?action=token",12)
        # Shared OAuth cap is still available; token sub-limit does not consume consent/MCP's own buckets.
        assert request(OAUTH+"?action=authorize")[0]==200
        assert request(MCP,b"fixture",{"Authorization":"Bearer fixture"})[0]==200
        time.sleep(2.1)
        assert request(OAUTH+"?action=token",b"refresh")[0]==200
        flood(MCP,40)
        # Native nested calls never consume public MCP rate buckets.
        assert all(request(NATIVE,b"fixture")[0]==200 for _ in range(5))
        time.sleep(2.1)
        assert request(MCP,b"after",{"Authorization":"Bearer fixture"})[0]==200
        print("PASS isolated Nginx endpoint limits, burst/recovery, Retry-After, auth/body forwarding and native independence")

if __name__=="__main__":
    main()
