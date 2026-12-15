#!/usr/bin/env python3
"""Disposable local backend for the existing integration suite.
Never use this configuration for production: the suite deliberately toggles
the data denial rule to prove that portable setup/runtime fail closed.
No privileged ports, system configuration changes, production data or secrets.
"""
import contextlib
import getpass
import grp
import os
from pathlib import Path
import signal
import subprocess
import sys
import tempfile
import time

def main():
    if len(sys.argv)!=5 or os.geteuid()==0:
        raise SystemExit("Require an unprivileged integration runner")
    root, cert, marker = (Path(p).resolve() for p in sys.argv[1:4])
    workers=int(sys.argv[4])
    if not any(p.name.startswith("mcpoauth-integration-") for p in root.parents):
        raise SystemExit("Disposable integration root required")
    if marker.parent not in root.parents or not 1<=workers<=20:
        raise SystemExit("Invalid fixture marker or worker count")
    if not root.is_dir() or not cert.is_file():
        raise SystemExit("Missing fixture")
    fpm=os.environ["MCP_FIXTURE_FPM"]
    nginx=os.environ["MCP_FIXTURE_NGINX"]
    opcache="on" if os.environ.get("MCP_HTTP_BACKEND")=="nginx-fpm-opcache-apache" else "off"
    sessions=marker.parent/"fpm-sessions"
    sessions.mkdir(mode=0o700,exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="fpm-backend-",dir=marker.parent) as tmp:
        tmp=Path(tmp)
        fpm_conf=tmp/"php-fpm.conf"
        fpm_conf.write_text(f"""[global]
pid = {tmp}/fpm.pid
error_log = /dev/stderr
daemonize = no
[fixture]
user = {getpass.getuser()}
group = {grp.getgrgid(os.getgid()).gr_name}
listen = 127.0.0.1:19000
listen.allowed_clients = 127.0.0.1
pm = static
pm.max_children = {workers}
clear_env = no
catch_workers_output = yes
chdir = {root}
php_admin_value[memory_limit] = 256M
php_admin_value[curl.cainfo] = {cert}
php_admin_value[openssl.cafile] = {cert}
php_admin_value[session.save_path] = {sessions}
php_admin_flag[display_errors] = off
php_admin_flag[opcache.enable] = {opcache}
php_admin_flag[opcache.validate_timestamps] = on
php_admin_value[opcache.revalidate_freq] = 0
php_admin_value[opcache.file_update_protection] = 0
php_admin_flag[opcache.enable_cli] = off
php_admin_value[cgi.fix_pathinfo] = 0
""")
        # Opt-in only for the dedicated real OAuth/media integration phase.
        # Ordinary regression traffic remains unthrottled.
        examples=Path(__file__).resolve().parents[1]/"docs/examples"
        rate_enabled=(marker.parent/"nginx-rate-policy").is_file()
        rate_http=f"include {examples}/nginx-rate-http.conf;" if rate_enabled else ""
        rate_server=f"include {examples}/nginx-rate-server.conf;" if rate_enabled else ""
        nginx_conf=tmp/"nginx.conf"
        nginx_conf.write_text(f"""worker_processes 1;
pid {tmp}/nginx.pid;
error_log stderr warn;
events {{ worker_connections 512; }}
http {{
    include /etc/nginx/mime.types;
    default_type application/octet-stream;
    access_log off;
    client_max_body_size 32m;
    client_body_temp_path {tmp}/client;
    fastcgi_temp_path {tmp}/fastcgi;
    proxy_temp_path {tmp}/proxy;
    uwsgi_temp_path {tmp}/uwsgi;
    scgi_temp_path {tmp}/scgi;
    {rate_http}
    server {{
        {rate_server}
        listen 127.0.0.1:18080;
        server_name localhost;
        root {root};
        index doku.php;
        location ~ /\\. {{ return 403; }}
        location ^~ /conf/ {{ return 403; }}
        location ^~ /bin/ {{ return 403; }}
        location ^~ /inc/ {{ return 403; }}
        location ^~ /vendor/ {{ return 403; }}
        location ^~ /lib/plugins/mcpoauth/vendor/ {{ return 403; }}
        # The admin page intentionally loads this one static public script.
        # An exact match does not expose the rest of the implementation.
        location = /lib/plugins/mcpoauth/src/admin-ui.js {{
            try_files $uri =404;
            add_header X-Content-Type-Options nosniff;
        }}
        location ^~ /lib/plugins/mcpoauth/src/ {{ return 403; }}
        location ^~ /data/ {{
            # Only for the negative exposure tests, never a deployment example.
            if (-f {marker}) {{ return 403; }}
            try_files $uri =404;
        }}
        location / {{ try_files $uri $uri/ =404; }}
        location ~ \\.php$ {{
            try_files $uri =404;
            fastcgi_pass 127.0.0.1:19000;
            fastcgi_read_timeout 120s;
            fastcgi_param QUERY_STRING $query_string;
            fastcgi_param REQUEST_METHOD $request_method;
            fastcgi_param CONTENT_TYPE $content_type;
            fastcgi_param CONTENT_LENGTH $content_length;
            fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
            fastcgi_param SCRIPT_NAME $fastcgi_script_name;
            fastcgi_param REQUEST_URI $request_uri;
            fastcgi_param DOCUMENT_URI $document_uri;
            fastcgi_param DOCUMENT_ROOT $document_root;
            fastcgi_param SERVER_PROTOCOL $server_protocol;
            fastcgi_param REQUEST_SCHEME https;
            fastcgi_param HTTPS on;
            fastcgi_param GATEWAY_INTERFACE CGI/1.1;
            fastcgi_param SERVER_SOFTWARE nginx/$nginx_version;
            fastcgi_param REMOTE_ADDR $remote_addr;
            fastcgi_param REMOTE_PORT $remote_port;
            fastcgi_param SERVER_ADDR $server_addr;
            fastcgi_param SERVER_PORT 18443;
            fastcgi_param SERVER_NAME $server_name;
            fastcgi_param REDIRECT_STATUS 200;
            # Missing Authorization must stay absent, not become an empty CGI variable.
            fastcgi_param HTTP_AUTHORIZATION $http_authorization if_not_empty;
        }}
    }}
}}
""")
        subprocess.run([fpm,"-t","-y",str(fpm_conf)],check=True)
        subprocess.run([nginx,"-t","-p",str(tmp)+"/","-c",str(nginx_conf)],check=True)
        stop=False
        def stopping(*_):
            nonlocal stop
            stop=True
        signal.signal(signal.SIGTERM,stopping)
        signal.signal(signal.SIGINT,stopping)
        children=[]
        try:
            children.append(subprocess.Popen([fpm,"-F","-O","-y",str(fpm_conf)]))
            children.append(subprocess.Popen([nginx,"-p",str(tmp)+"/","-c",str(nginx_conf),"-g","daemon off;"]))
            while not stop:
                if any(c.poll() is not None for c in children):
                    raise RuntimeError("Fixture backend exited unexpectedly")
                time.sleep(.1)
        finally:
            for c in children:
                if c.poll() is None:
                    with contextlib.suppress(ProcessLookupError):c.terminate()
            for c in children:
                try:c.wait(timeout=3)
                except subprocess.TimeoutExpired:
                    c.kill();c.wait()

if __name__=="__main__":
    main()
