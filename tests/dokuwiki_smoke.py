#!/usr/bin/env python3
"""Exercise the actual DokuWiki release and upstream MCP over local HTTPS.
All accounts, credentials and pages are disposable; nothing contacts production.
"""
import base64
import fcntl
import contextlib
from concurrent.futures import ThreadPoolExecutor
import hashlib
import http.client
import http.cookiejar
import http.server
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import signal
import ssl
import sqlite3
import subprocess
import sys
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
CURRENT_VERSION = (ROOT / "VERSION").read_text().strip()
_core_version, _rc_sep, _rc_number = CURRENT_VERSION.partition("-rc.")
_version_parts = _core_version.split(".")
NEXT_VERSION = (_core_version+"-rc."+str(int(_rc_number)+1) if _rc_sep else
                ".".join(_version_parts[:2] + [str(int(_version_parts[2]) + 1)]))
BASE = "https://localhost:18443"
ISSUER = BASE + "/lib/plugins/mcpoauth"
MCP = ISSUER + "/mcp.php"
UPSTREAM = BASE + "/lib/plugins/mcp/mcp.php"
CALLBACK = "https://127.0.0.1:18443/callback"
USER = "mcp_agent"
PASSWORD = secrets.token_hex(24)
SECRET = secrets.token_hex(32)
CLIENT = "fixture-chatgpt"

def command(*args, **kwargs):
    return subprocess.check_output(args, text=True, **kwargs).strip()

def php_string(value):
    return "'" + str(value).replace("\\", "\\\\").replace("'", "\\'") + "'"

class Proxy(http.server.BaseHTTPRequestHandler):
    deny_data = False
    native_intent_hook = None
    native_read_hook = None
    native_unavailable = False
    def log_message(self, *_):
        pass
    def do_GET(self):
        self.forward()
    def do_POST(self):
        self.forward()
    def forward(self):
        path = self.path
        # Local cross-origin OAuth client fixture. Never log the callback query.
        if self.headers.get("Host")=="127.0.0.1:18443" and urllib.parse.urlsplit(path).path=="/callback":
            body=b"Fixture callback reached"
            self.send_response(200)
            self.send_header("Content-Type","text/plain")
            self.send_header("Cache-Control","no-store")
            self.send_header("Content-Length",str(len(body)))
            self.end_headers();self.wfile.write(body);return
        if self.deny_data and urllib.parse.urlsplit(path).path.startswith("/data/"):
            self.send_response(403)
            self.send_header("Content-Length", "0")
            self.end_headers()
            return
        if path == "/.well-known/oauth-authorization-server/lib/plugins/mcpoauth":
            path = "/lib/plugins/mcpoauth/oauth.php?action=metadata"
        elif path == "/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php":
            path = "/lib/plugins/mcpoauth/oauth.php?action=resource-metadata"
        n = int(self.headers.get("Content-Length", "0"))
        body = self.rfile.read(n) if n else None
        hook=type(self).native_intent_hook
        if hook is not None and body and urllib.parse.urlsplit(path).path=="/lib/plugins/mcp/mcp.php":
            payload=json.loads(body)
            if payload.get("params",{}).get("name")=="plugin_mcpoauth_executeMediaIntent":
                hook(payload["params"]["arguments"]["nonce"])
        if type(self).native_unavailable and urllib.parse.urlsplit(path).path=="/lib/plugins/mcp/mcp.php":
            self.send_response(503);self.send_header("Content-Length","0");self.end_headers();return
        read_hook=type(self).native_read_hook
        if read_hook is not None and body and urllib.parse.urlsplit(path).path=="/lib/plugins/mcp/mcp.php":
            payload=json.loads(body)
            read_hook(payload.get("params",{}).get("name"))
        headers = {k:v for k,v in self.headers.items()
                   if k.lower() not in ("connection", "transfer-encoding", "host")}
        headers.update({"Host":"localhost:18443","X-Forwarded-Proto":"https"})
        conn = http.client.HTTPConnection("127.0.0.1",18080,timeout=60)
        try:
            conn.request(self.command,path,body=body,headers=headers)
            r=conn.getresponse()
            data=r.read()
            self.send_response(r.status)
            for k,v in r.getheaders():
                if k.lower() not in ("connection","transfer-encoding","content-length","date","server"):
                    self.send_header(k,v)
            self.send_header("Content-Length",str(len(data)))
            self.end_headers()
            self.wfile.write(data)
        finally:
            conn.close()

class AttachmentFixture(http.server.BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass
    def do_GET(self):
        if self.path=="/redirect":
            self.send_response(302)
            self.send_header("Location","https://127.0.0.1/private")
            self.end_headers()
            return
        if self.path in ("/large.3mf","/small.3mf","/dtd.3mf","/ratio.3mf","/crc.3mf"):
            fixture=Path(os.environ["MCP_3MF_FIXTURES"])/self.path[1:]
            self.send_response(200)
            self.send_header("Content-Type","application/octet-stream")
            self.send_header("Content-Length",str(fixture.stat().st_size))
            self.end_headers()
            with contextlib.suppress(BrokenPipeError,ConnectionResetError,ssl.SSLError):
                with fixture.open("rb") as f: shutil.copyfileobj(f,self.wfile,65536)
            return
        if self.path in ("/stream.stl","/stream-small.stl","/stream-invalid.stl","/stream-overflow.stl"):
            import struct
            limit=128*1048576 if self.path in ("/stream.stl","/stream-overflow.stl") else 16*1048576
            count=(limit-84)//50
            total=limit+1 if self.path=="/stream-overflow.stl" else 84+50*count
            header=bytes(80)+struct.pack("<I",count+(1 if self.path=="/stream-invalid.stl" else 0))
            self.send_response(200)
            self.send_header("Content-Type","application/octet-stream")
            self.send_header("Content-Length",str(total))
            self.end_headers()
            with contextlib.suppress(BrokenPipeError,ConnectionResetError,ssl.SSLError):
                self.wfile.write(header)
                chunk=bytes(1048576)
                left=total-len(header)
                while left:
                    n=min(left,len(chunk));self.wfile.write(chunk[:n]);left-=n
            return
        if self.path=="/oversize":
            payload=b"x"*(12582912+1)
        elif self.path=="/extended.png":
            payload=self.server.extended
        elif self.path=="/large.png":
            payload=self.server.first
        elif self.path=="/replacement.png":
            payload=self.server.second
        else:
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header("Content-Type","application/octet-stream")
        self.send_header("Content-Length",str(len(payload)))
        self.end_headers()
        with contextlib.suppress(BrokenPipeError,ConnectionResetError,ssl.SSLError):
            self.wfile.write(payload)

def large_png(seed,side=256):
    import random,struct,zlib
    rng=random.Random(seed)
    def chunk(kind,data):
        return struct.pack(">I",len(data))+kind+data+struct.pack(">I",zlib.crc32(kind+data)&0xffffffff)
    w=h=side
    raw=b"".join(b"\0"+rng.randbytes(w*3) for _ in range(h))
    return bytes.fromhex("89504e470d0a1a0a")+chunk(b"IHDR",struct.pack(">IIBBBBB",w,h,8,2,0,0,0))+chunk(b"IDAT",zlib.compress(raw))+chunk(b"IEND",b"")

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*_args,**_kwargs):
        return None

def main():
    with tempfile.TemporaryDirectory(prefix="mcpoauth-integration-") as tmp:
        tmp=Path(tmp)
        wiki=tmp/"wiki";wiki.mkdir()
        state=tmp/"state";state.mkdir(mode=0o700)
        fixture_meta=None
        if os.environ.get("MCP_UPSTREAM_ARCHIVE"):
            from upstream_fixture import read_metadata, extract, allowed
            fixture_meta=read_metadata(os.environ["MCP_UPSTREAM_METADATA"])
            assert allowed(fixture_meta["version"]), "Exact release gate not enabled in test checkout"
            extract(os.environ["MCP_UPSTREAM_ARCHIVE"],fixture_meta,wiki)
        else:
            assert os.environ.get("MCP_MORT_FIXTURE","c")=="c", "Missing original reviewed upstream archive"
            tar=tmp/"dokuwiki.tgz"
            subprocess.run(["curl","-fLsS","--retry","3","-o",str(tar),
                "https://github.com/dokuwiki/dokuwiki/releases/download/release-2026-07-14c/dokuwiki-2026-07-14c.tgz"],check=True)
            with tar.open("rb") as f:
                mort_digest=hashlib.file_digest(f,"sha256").hexdigest()
            assert mort_digest=="7e9b4dcb5ecb91a57f71b9b77dcec7bcf929959881464796611349ed1d183176", "Mort c fixture differs from verified CI baseline"
            print("PASS pinned DokuWiki Mort c fixture SHA-256:",mort_digest,flush=True)
            subprocess.run(["tar","-xzf",str(tar),"-C",str(wiki),"--strip-components=1"],check=True)
        upstream=wiki/"lib/plugins/mcp"
        upstream_commit="c44faefa170c63435ccd19c3a25e84e2e2a24c53"
        subprocess.run(["git","init","-q",str(upstream)],check=True)
        subprocess.run(["git","-C",str(upstream),"fetch","--depth","1","https://github.com/cosmocode/dokuwiki-plugin-mcp.git",upstream_commit],check=True)
        subprocess.run(["git","-C",str(upstream),"checkout","--detach","FETCH_HEAD"],check=True)
        assert command("git","-C",str(upstream),"rev-parse","HEAD")==upstream_commit
        print("Upstream MCP fixture:",upstream_commit,flush=True)
        shutil.rmtree(upstream/".git")
        print("Fixture PHP:",command("php","-r","echo PHP_VERSION;"),flush=True)
        # Actual WRAP release matching the production plugin.info date. No floating HEAD.
        wrap=wiki/"lib/plugins/wrap"
        wrap_commit="fa67e7a80de989acd188fa6e714eba9b92d74a2b"
        subprocess.run(["git","init","-q",str(wrap)],check=True)
        subprocess.run(["git","-C",str(wrap),"fetch","--depth","1","https://github.com/selfthinker/dokuwiki_plugin_wrap.git",wrap_commit],check=True)
        subprocess.run(["git","-C",str(wrap),"checkout","--detach","FETCH_HEAD"],check=True)
        assert command("git","-C",str(wrap),"rev-parse","HEAD")==wrap_commit
        shutil.rmtree(wrap/".git")
        print("PASS pinned WRAP 2026-06-02 installed in fixture",flush=True)
        plugin=wiki/"lib/plugins/mcpoauth";plugin.mkdir()
        for f in ("VERSION","plugin.info.txt","README.md","README.en.md","composer.json","composer.lock","oauth.php","mcp.php","config.example.php","admin.php","admin.svg","logo.svg","storage-check.php","action.php","remote.php"):
            shutil.copy(ROOT/f,plugin/f)
        for d in ("src","vendor","lang","docs"):
            shutil.copytree(ROOT/d,plugin/d)
        (wiki/"conf/local.php").write_text("""<?php
$conf['title']='MCP disposable fixture';
$conf['useacl']=1;
$conf['authtype']='authplain';
$conf['superuser']='@admin';
$conf['manager']='';
$conf['remote']=1;
$conf['remoteuser']='@mcp';
$conf['baseurl']='https://localhost:18443';
$conf['basedir']='/';
$conf['securecookie']=0;
$conf['allowdebug']=0;
$conf['dontlog']='debug';
$conf['mediarevisions']=1;
""")
        pwdhash=command("php","-r","echo password_hash($argv[1], PASSWORD_DEFAULT);",PASSWORD)
        admin_password=secrets.token_hex(24)
        admin_hash=command("php","-r","echo password_hash($argv[1], PASSWORD_DEFAULT);",admin_password)
        (wiki/"conf/users.auth.php").write_text("# Disposable fixture\n"+USER+":"+pwdhash+":MCP Fixture:mcp@example.invalid:mcp\n"+"fixture_admin:"+admin_hash+":Fixture Admin:admin@example.invalid:admin\n")
        (wiki/"conf/acl.auth.php").write_text("# Disposable fixture\n* @ALL 0\n* @mcp 4\nsecret:* @mcp 0\nmediaopen:* @mcp 4\nmediahistory:* @mcp 16\nmediawrite:* @mcp 16\nmediaupload:* @mcp 8\nmediaopen:sample.txt @mcp 0\nsecret:hidden.txt @mcp 4\n")
        guard=wiki/"conf/mcpoauth-media.lock"
        guard.touch()
        guard.chmod(0o600)
        (wiki/"data/pages/start.txt").write_text("====== Fixture ======\n")
        (wiki/"data/pages/nodered.txt").write_text("====== Node-RED ======\nOriginal content\n")
        (wiki/"data/pages/secret").mkdir(exist_ok=True)
        (wiki/"data/pages/secret/private.txt").write_text("Forbidden fixture\n")
        # Media ACL uses namespace permissions, not the identically named page ID.
        for namespace,name,content in [
            ("mediaopen","sample.txt",b"fixture-media-allowed"),
            ("secret","hidden.txt",b"fixture-media-forbidden"),
            ("mediaopen","large.txt",b"x"*65537),
            ("mediaopen","binary.png",base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lWQAAAAASUVORK5CYII=")),
        ]:
            folder=wiki/"data/media"/namespace
            folder.mkdir(parents=True,exist_ok=True)
            (folder/name).write_bytes(content)
        native=command("php","-r",
            'define("DOKU_INC",$argv[1]."/"); define("NOSESSION",true); $_SERVER["HTTP_HOST"]="localhost:18443"; $_SERVER["DOCUMENT_ROOT"]=$argv[1]; require DOKU_INC."inc/init.php"; echo \\dokuwiki\\JWT::fromUser("mcp_agent")->getToken();',
            str(wiki))
        assert len(native)>60 and native.count(".")==2,"Fixture native token generation"
        cert=tmp/"cert.pem";certkey=tmp/"cert.key"
        subprocess.run(["openssl","req","-x509","-newkey","rsa:2048","-nodes","-days","1","-subj","/CN=localhost",
            "-addext","subjectAltName=DNS:localhost,DNS:files.example.com","-keyout",str(certkey),"-out",str(cert)],
            check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        subprocess.run(["openssl","genpkey","-algorithm","RSA","-pkeyopt","rsa_keygen_bits:2048","-out",str(state/"private.pem")],check=True,
                       stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        subprocess.run(["openssl","pkey","-in",str(state/"private.pem"),"-pubout","-out",str(state/"public.pem")],check=True)
        for key in ("private.pem","public.pem"):
            (state/key).chmod(0o600)
        clienthash=command("php","-r","echo password_hash($argv[1], PASSWORD_DEFAULT);",SECRET)
        cfg={"issuer":ISSUER,"resource":MCP,"upstream":UPSTREAM,"user":USER,"upstream_token":native,
             "client_id":CLIENT,"client_secret_hash":clienthash,"redirect_uri":CALLBACK,
             "state_dir":str(state),"encryption_key":secrets.token_hex(32)}
        conf=state/"local.php"
        conf.write_text("<?php return [\n"+",\n".join(php_string(k)+"=>"+php_string(v) for k,v in cfg.items())+
                        ",\n'enable_writes'=>true,\n'write_pages'=>['playground:mcpoauth_fixture','nodered'],\n'media_write_ids'=>['mediawrite:sample.png','mediawrite:bad.png','mediawrite:large_import.png','mediawrite:batch-a.png','mediawrite:batch-b.png','mediawrite:batch-c.png','mediawrite:batch-d.png','mediawrite:extended.png','mediawrite:copy.png','mediawrite:move-source.png','mediawrite:move-target.png','mediawrite:move-denied.png','mediaupload:limited.png','secret:forbidden.png'],\n'media_write_epoch'=>'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',\n'media_file_hosts'=>['files.example.com','private.example.com'],\n];\n")
        conf.chmod(0o600)
        (wiki/"conf/mcpoauth.path").write_text(str(conf)+"\n")
        log=tmp/"php.log"
        apache_probe=os.environ.get("MCP_HTTP_BACKEND")=="nginx-fpm-opcache-apache"
        fpm_backend=os.environ.get("MCP_HTTP_BACKEND") in ("nginx-fpm","nginx-fpm-opcache-apache")
        deny_marker=tmp/"nginx-deny-data"
        def set_data_denial(enabled):
            if fpm_backend:
                # The outer proxy never enforces data denial in this mode.
                Proxy.deny_data=False
                if enabled:deny_marker.touch(mode=0o600)
                else:deny_marker.unlink(missing_ok=True)
            else:
                Proxy.deny_data=enabled
        def start_backend(root,workers,logf):
            if fpm_backend:
                args=[sys.executable,str(ROOT/"tests/fpm_fixture.py"),str(root),str(cert),str(deny_marker),str(workers)]
            else:
                args=["php","-d","memory_limit=256M","-d","opcache.enable_cli=0","-d","curl.cainfo="+str(cert),
                      "-d","display_errors=0","-S","127.0.0.1:18080","-t",str(root)]
            return subprocess.Popen(args,cwd=str(root),env={**os.environ,"PHP_CLI_SERVER_WORKERS":str(workers)},
                                    stdout=logf,stderr=logf,start_new_session=True)
        set_data_denial(False)
        with log.open("w") as logf:
            # Nested requests consume another worker.
            proc=start_backend(wiki,20,logf)
            server=http.server.ThreadingHTTPServer(("127.0.0.1",18443),Proxy)
            tls=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);tls.load_cert_chain(cert,certkey)
            server.socket=tls.wrap_socket(server.socket,server_side=True)
            thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
            attachment=None
            if os.environ.get("MCP_FILE_IMPORT_TEST")=="1":
                # The CI runner alone maps this globally routable address to loopback
                # and the reserved example hostname to that address. No external traffic.
                attachment=http.server.ThreadingHTTPServer(("93.184.216.34",443),AttachmentFixture)
                attachment.first=large_png(1);attachment.second=large_png(2);attachment.extended=large_png(3,1800)
                attachment.socket=tls.wrap_socket(attachment.socket,server_side=True)
                threading.Thread(target=attachment.serve_forever,daemon=True).start()
            try:
                ctx=ssl.create_default_context(cafile=str(cert))
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                def req(url,data=None,token=None,origin=None,accept=None):
                    headers={}
                    if accept is not None: headers["Accept"]=accept
                    if origin is not None:headers["Origin"]=origin
                    if token:headers["Authorization"]="Bearer "+token
                    if isinstance(data,dict):
                        data=urllib.parse.urlencode(data,doseq=True).encode()
                        headers["Content-Type"]="application/x-www-form-urlencoded"
                    elif isinstance(data,bytes):headers["Content-Type"]="application/json"
                    request=urllib.request.Request(url,data,headers)
                    try:
                        with opener.open(request,timeout=70) as r:return r.status,r.headers,r.read()
                    except urllib.error.HTTPError as e:return e.code,e.headers,e.read()
                def status(result,expected,label):
                    assert result[0]==expected,f"{label}: expected HTTP {expected}, got {result[0]}: {result[2][:250]!r}"
                    print("PASS",label,flush=True)
                    return result
                def js(result):return json.loads(result[2])
                def rpc(url,method,params=None,token=None,id=1):
                    payload={"jsonrpc":"2.0","method":method,"params":params or {}}
                    if id is not None:payload["id"]=id
                    return req(url,json.dumps(payload).encode(),token)
                def tool(name,args=None,token=None,url=MCP):
                    r=rpc(url,"tools/call",{"name":name,"arguments":args or {}},token)
                    assert r[0]==200,f"Tool {name} HTTP {r[0]}: {r[2][:250]!r}"
                    return js(r)
                def result(r):
                    assert r["result"]["isError"] is False,f"Unexpected tool error: {r!r}"
                    t=r["result"]["content"][0]["text"]
                    try:return json.loads(t)
                    except (ValueError,TypeError):return t
                def rejected(r,label):
                    assert "error" in r or r.get("result",{}).get("isError") is True,label
                    print("PASS",label,flush=True)
                for _ in range(40):
                    if proc.poll() is not None:
                        raise RuntimeError("Integration backend exited before readiness")
                    try:
                        if req(ISSUER+"/oauth.php?action=metadata")[0] in (200,500):break
                    except (OSError,urllib.error.URLError):pass
                    time.sleep(.25)
                else:
                    raise RuntimeError("Integration backend readiness timed out")
                if fpm_backend:
                    probe=wiki/"fixture-sapi.php"
                    # Emit booleans only, never actual credentials or server variables.
                    probe.write_text("""<?php header('Content-Type: application/json');
                    echo json_encode(['sapi'=>PHP_SAPI,'version'=>PHP_VERSION,
                    'auth_present'=>isset($_SERVER['HTTP_AUTHORIZATION']),
                    'redirect_auth_present'=>isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']),
                    'basic_user_present'=>isset($_SERVER['PHP_AUTH_USER']),
                    'synthetic_bearer_matches'=>($_SERVER['HTTP_AUTHORIZATION']??null)==='Bearer fixture-header-probe']);""")
                    try:
                        identity=js(status(req(BASE+"/fixture-sapi.php"),200,"actual PHP-FPM SAPI probe"))
                        assert identity=={"sapi":"fpm-fcgi","version":command("php","-r","echo PHP_VERSION;"),
                            "auth_present":False,"redirect_auth_present":False,"basic_user_present":False,
                            "synthetic_bearer_matches":False}, "Missing Authorization must stay absent in PHP-FPM"
                        received=js(status(req(BASE+"/fixture-sapi.php",token="fixture-header-probe"),200,
                                           "PHP-FPM synthetic bearer forwarding"))
                        assert received["auth_present"] and received["synthetic_bearer_matches"]
                        print("PASS real Nginx FastCGI backend and absent/present Authorization semantics",identity["version"],flush=True)
                    finally:probe.unlink()
                if fpm_backend:
                    asset=status(req(ISSUER+"/src/admin-ui.js"),200,"public admin JavaScript asset")
                    assert asset[2]==(ROOT/"src/admin-ui.js").read_bytes()
                    assert asset[1].get("Content-Type","").split(";")[0] in ("application/javascript","text/javascript")
                    for name in ("bootstrap.php","OAuth.php","admin-ui.css"):
                        status(req(ISSUER+"/src/"+name),403,"private implementation path denied: "+name)
                    print("PASS exact admin script allowlist, private src remains denied",flush=True)
                meta=js(status(req(BASE+"/.well-known/oauth-authorization-server/lib/plugins/mcpoauth"),200,"OAuth discovery"))
                assert meta["issuer"]==ISSUER and meta["code_challenge_methods_supported"]==["S256"]
                rm=js(status(req(BASE+"/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php"),200,"resource discovery"))
                assert rm["resource"]==MCP
                unauth=status(rpc(MCP,"tools/list"),401,"MCP authentication required")
                assert "resource_metadata" in unauth[1]["WWW-Authenticate"]
                status(req(MCP,b'{"jsonrpc":"2.0","id":1,"method":"tools/list"}',origin="https://untrusted.example.invalid"),403,"cross-origin RPC denied")
                assert result(tool("core_whoAmI",token=native,url=UPSTREAM))["login"]==USER
                # A browser must have its own session, not the native API token session.
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                verifier=secrets.token_urlsafe(64)
                challenge=base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip("=")
                q={"action":"authorize","client_id":CLIENT,"redirect_uri":CALLBACK,"response_type":"code","scope":"wiki:read wiki:write wiki:media:read",
                   "state":secrets.token_hex(24),"code_challenge":challenge,"code_challenge_method":"S256","resource":MCP}
                def url(q):return ISSUER+"/oauth.php?"+urllib.parse.urlencode(q)
                invalid_pkce=js(status(req(url({**q,"code_challenge_method":"plain"})),400,"plain PKCE rejected"))
                assert invalid_pkce["error"]=="invalid_request"
                status(req(url({**q,"redirect_uri":"https://other.example.invalid/"})),400,"unregistered callback rejected")
                anonymous_consent=status(req(url(q)),403,"consent requires wiki login")
                assert b"access_denied / login_required" in anonymous_consent[2]
                status(req(url(q),token="fixture-header-probe"),403,"consent denies bearer authentication")
                status(req(url({**q,"u":USER,"p":"not-a-password"})),403,"URL credentials denied")
                status(req(url({**q,"resource":"https://other.example.invalid/mcp"})),400,"wrong resource denied")
                login=req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                assert login[0] in (200,302,303),f"Wiki login HTTP {login[0]}"
                first=status(req(url(q),origin="null"),200,"opaque-origin OAuth navigation")
                assert "form-action 'self' https://127.0.0.1:18443;" in first[1]["Content-Security-Policy"]
                assert "frame-ancestors 'none'" in first[1]["Content-Security-Policy"]
                # Real browser regression: unlike urllib, Chromium enforces CSP
                # on redirects after form POST. Separate browser login/session.
                if os.environ.get("MCP_BROWSER_TEST")=="1":
                    from playwright.sync_api import sync_playwright
                    with sync_playwright() as pw:
                        browser=pw.chromium.launch(headless=True)
                        context=browser.new_context(ignore_https_errors=True)
                        page=context.new_page()
                        page.goto(BASE+"/doku.php?do=login")
                        page.locator('input[name="u"]').fill(USER)
                        page.locator('input[name="p"]').fill(PASSWORD)
                        page.locator('input[name="p"]').press("Enter")
                        page.wait_for_load_state("load")
                        browser_q={**q,"state":secrets.token_hex(24),"ui_locales":"cs-CZ"}
                        page.goto(url(browser_q))
                        assert page.get_by_role("button",name="Povolit",exact=True).is_visible()
                        page.get_by_role("button",name="Povolit",exact=True).click()
                        page.wait_for_url(re.compile(re.escape(CALLBACK)+r"\?.+"),timeout=15000)
                        browser_values=urllib.parse.parse_qs(urllib.parse.urlparse(page.url).query)
                        assert browser_values.get("state")==[browser_q["state"]] and browser_values.get("code")
                        assert "Fixture callback reached" in page.locator("body").inner_text()
                        # Verify the received authorization code can actually be exchanged.
                        browser_tokens=js(status(req(meta["token_endpoint"],{
                            "grant_type":"authorization_code","client_id":CLIENT,"client_secret":SECRET,
                            "redirect_uri":CALLBACK,"code":browser_values["code"][0],
                            "code_verifier":verifier,"resource":MCP}),200,"real browser callback code exchanged"))
                        assert result(tool("core_whoAmI",token=browser_tokens["access_token"]))["login"]==USER
                        context.close();browser.close()
                    print("PASS Chromium consent POST follows registered cross-origin callback",flush=True)
                    # Run the actual static picker in Chromium with a mock host.
                    # This proves component behavior, not the real ChatGPT bridge.
                    with sync_playwright() as pw:
                        browser=pw.chromium.launch(headless=True)
                        page=browser.new_page(ignore_https_errors=True)
                        page.goto(BASE+"/doku.php?id=start")
                        page.evaluate("""() => {
                            window.calls=[];
                            window.openai={
                                toolOutput:{writeConfigured:false},
                                selectFiles:async()=>[{fileId:'file_fixture',fileName:'fixture.png',mimeType:'image/png'}],
                                uploadFile:async(file,opts)=>{if(opts?.library){window.exported={name:file.name,size:file.size,bytes:Array.from(new Uint8Array(await file.arrayBuffer()))};}return {fileId:'file_local'};},
                                getFileDownloadUrl:async()=>({downloadUrl:'https://files.example.com/signed?fixture=secret'}),
                                callTool:async(name,args)=>{
                                    window.calls.push({name,args});
                                    if(name==='core_pickerExportMedia')return {isError:false,_meta:{attachment:{id:args.media,revision:123,size:3,encoding:'base64',data:'YWJj',sha256:window.badExport?'0'.repeat(64):'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad'}}};
                                    const data=name==='core_pickerProbeMediaFile'
                                      ?{host:'files.example.com',configured:true,fetched:false}
                                      :{ok:true,id:args.media,revision:123,sha256:'a'.repeat(64)};
                                    return {content:[{type:'text',text:JSON.stringify(data)}]};
                                }
                            };
                        }""")
                        page.set_content((ROOT/"src/media-picker.html").read_text())
                        assert not page.locator("#writes").is_visible()
                        page.locator("#library").click()
                        page.wait_for_function("document.getElementById('chosen').textContent==='fixture.png'")
                        assert page.evaluate("window.calls.length")==0
                        page.locator("#probe").click()
                        page.wait_for_function("document.getElementById('status').textContent.includes('files.example.com')")
                        assert page.evaluate("window.calls[0].name")=="core_pickerProbeMediaFile"
                        assert "fixture=secret" not in page.locator("body").inner_text()
                        page.evaluate("window.openai.toolOutput.writeConfigured=true;window.dispatchEvent(new Event('openai:set_globals'))")
                        assert page.locator("#writes").is_visible()
                        page.locator("#media").fill("playground:fixture.png")
                        assert page.locator("#submit").is_disabled()
                        page.locator("#confirm").check()
                        page.locator("#submit").click()
                        page.wait_for_function("document.getElementById('status').textContent.includes('Zápis potvrzen')")
                        assert page.evaluate("window.calls[1].name")=="core_pickerUploadMediaFile"
                        assert page.locator("#submit").is_disabled()
                        page.locator("#local").set_input_files({"name":"local.png","mimeType":"image/png","buffer":b"fixture"})
                        page.wait_for_function("document.getElementById('chosen').textContent==='local.png'")
                        assert page.evaluate("window.calls.length")==2
                        page.locator("#op").select_option("replace")
                        page.locator("#revision").fill("123")
                        page.locator("#sha").fill("a"*64)
                        assert page.locator("#submit").is_disabled()
                        page.locator("#confirm").check()
                        page.locator("#submit").click()
                        page.wait_for_function("window.calls.length===3")
                        assert page.evaluate("window.calls[2].name")=="core_pickerReplaceMediaFile"
                        assert page.evaluate("window.calls[2].args.file.file_id")=="file_local"
                        assert page.evaluate("window.calls[2].args.expected_revision")==123
                        assert "fixture=secret" not in page.locator("body").inner_text()
                        page.locator("#exportMedia").fill("wiki:fixture.txt")
                        assert page.locator("#exportSubmit").is_disabled()
                        page.locator("#exportConfirm").check()
                        page.locator("#exportSubmit").click()
                        page.wait_for_function("document.getElementById('status').textContent.includes('Přenos do ChatGPT potvrzen')")
                        assert page.evaluate("window.exported")=={"name":"fixture.txt","size":3,"bytes":[97,98,99]}
                        page.evaluate("window.badExport=true;window.exported=null")
                        page.locator("#exportConfirm").check()
                        page.locator("#exportSubmit").click()
                        page.wait_for_function("document.getElementById('status').textContent.includes('Operace se nezdařila')")
                        assert page.evaluate("window.exported") is None
                        print("PASS Chromium export requires explicit confirmation and verifies SHA-256 before host upload (mock host)",flush=True)
                        browser.close()
                    print("PASS Chromium picker explicit selection, no automatic writes, consent and private descriptor handoff (mock host)",flush=True)
                csrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',first[2]).group(1).decode()
                # A second form or reload must not overwrite the first pending consent.
                second=status(req(url({**q,"ui_locales":"cs-CZ"}),origin="https://chatgpt.com"),200,"cross-origin Czech OAuth navigation")
                assert b'<html lang="cs">' in second[2] and "Povolit".encode() in second[2]
                csrf2=re.search(rb'name="csrf" value="([a-f0-9]+)"',second[2]).group(1).decode()
                import html
                action=html.unescape(re.search(rb'<form method="post" action="([^"]+)"',second[2]).group(1).decode())
                assert urllib.parse.parse_qs(urllib.parse.urlparse(action).query)==urllib.parse.parse_qs(urllib.parse.urlparse(url({**q,"ui_locales":"cs-CZ"})).query)
                status(req(url(q),{"csrf":csrf,"approve":"yes"},origin="https://untrusted.example.invalid"),403,"foreign-origin consent POST denied")
                bad=status(req(url(q),{"csrf":"invalid","approve":"yes"},origin="null"),403,"opaque-origin POST still requires CSRF")
                assert b"csrf_missing" in bad[2]
                missing=status(req(url(q),{"csrf":"0"*64,"approve":"yes"}),403,"unknown consent rejected")
                assert b"consent_not_found" in missing[2]
                altered=status(req(url({**q,"ui_locales":"cs-CZ","state":"changed"}),{"csrf":csrf2,"approve":"yes"}),403,"changed request rejected")
                assert b"request_changed" in altered[2]
                replay=status(req(action,{"csrf":csrf2,"approve":"yes"}),403,"failed consent cannot be replayed")
                assert b"consent_not_found" in replay[2]
                approved=status(req(url(dict(reversed(list(q.items())))),{"csrf":csrf,"approve":"yes"},origin="null"),302,"opaque-origin first consent survives other forms and reordered query")
                replay=status(req(url(q),{"csrf":csrf,"approve":"yes"}),403,"approved consent cannot be replayed")
                assert b"consent_not_found" in replay[2]
                callback=urllib.parse.urlparse(approved[1]["Location"])
                assert callback.scheme+"://"+callback.netloc+callback.path==CALLBACK
                values=urllib.parse.parse_qs(callback.query)
                assert values["state"]==[q["state"]]
                body={"grant_type":"authorization_code","client_id":CLIENT,"client_secret":SECRET,"redirect_uri":CALLBACK,
                      "code":values["code"][0],"code_verifier":verifier,"resource":MCP}
                status(req(meta["token_endpoint"],{**body,"resource":"https://other.example.invalid/mcp"}),400,"token exchange wrong resource denied")
                status(req(meta["token_endpoint"],{**body,"code_verifier":"b"*64}),400,"wrong PKCE rejected")
                status(req(meta["token_endpoint"],body,origin="null"),403,"opaque-origin token exchange denied")
                tokens=js(status(req(meta["token_endpoint"],body),200,"OAuth exchange"))
                token=tokens["access_token"]
                status(req(meta["token_endpoint"],body),400,"authorization code reuse denied")
                status(rpc(MCP,"tools/list",token=native),401,"native token not an OAuth token")
                assert token!=native
                security_paths=list(state.glob("monitor-security-????-??-??.txt"))
                assert security_paths
                security_rows=[]
                for p in security_paths:
                    assert p.stat().st_mode&0o777==0o600 and p.stat().st_size<=65536
                    security_rows.extend(json.loads(row) for row in p.read_text().splitlines() if row)
                assert {"security_token_denied","security_origin_denied","security_oauth_exchange_denied","security_consent_denied"} <= {r["method"] for r in security_rows}
                assert all(r["tool"]=="" and r["outcome"]=="http_error" and all(r[k]==0 for k in ("in","out","ms","media_in","media_out","guard_hits","hold_ms")) for r in security_rows)
                print("PASS isolated security telemetry from real HTTP rejections",flush=True)
                if apache_probe:
                    from apache_tls_fixture import check_apache
                    check_apache(wiki,state,cert,certkey,token,native,USER,ISSUER,MCP)
                initialized=js(status(rpc(MCP,"initialize",{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"fixture","version":"1"}},token),200,"MCP initialize"))
                assert "protocolVersion" in initialized["result"]
                status(rpc(MCP,"notifications/initialized",token=token,id=None),202,"MCP notification")
                tools=js(status(rpc(MCP,"tools/list",token=token),200,"filtered tools list"))["result"]["tools"]
                names={t["name"] for t in tools}
                assert "core_savePage" in names and "core_getPageInfo" in names and "plugin_acl_addAcl" not in names
                assert "core_deletePage" not in names, "Deletion must be disabled by default"
                assert {"core_listMedia","core_getMediaInfo","core_getMedia","core_getMediaHistory","core_getMediaUsage","core_searchMedia","core_getMediaInventory"} <= names, "Media tools missing from OAuth discovery"
                assert not ({"core_saveMedia","plugin_mcpoauth_executeMediaIntent"} & names)
                assert {"core_uploadMedia","core_uploadMediaFile","core_replaceMedia","core_deleteMedia","core_restoreMedia"}<=names
                auth_status=result(tool("core_getAccessStatus",token=token))
                assert auth_status["media_version_supported"] and auth_status["binary_enabled"]
                if fixture_meta is not None:
                    assert result(tool("core_getWikiVersion",token=token))==fixture_meta["version"], "Live upstream version mismatch"
                assert set(auth_status["granted_scopes"])=={"wiki:read","wiki:write","wiki:media:read"}
                assert set(auth_status["configured_scopes"])=={"wiki:read","wiki:write","wiki:media:read","wiki:media:write"}
                assert auth_status["media_write_configured"] and not auth_status["media_write_authorized"] and not auth_status["media_write_acl_all"]
                for name,scope in [("core_getMedia","wiki:media:read"),("core_uploadMediaFile","wiki:media:write"),("core_savePage","wiki:write")]:
                    d=next(t for t in tools if t["name"]==name)
                    assert d["securitySchemes"]==d["_meta"]["securitySchemes"]==[{"type":"oauth2","scopes":["wiki:read",scope]}]
                before_missing=tool("core_uploadMediaFile",{"media":"mediawrite:sample.png","file":{"file_id":"fixture","download_url":"https://files.example.com/signed"}},token)
                assert before_missing["result"]["isError"]
                hint=before_missing["result"]["_meta"]["mcp/www_authenticate"][0]
                assert 'error="insufficient_scope"' in hint and 'error_description=' in hint and 'resource_metadata=' in hint
                assert set(re.search(r'scope="([^"]+)"',hint).group(1).split())=={"wiki:read","wiki:write","wiki:media:read","wiki:media:write"}
                assert not (wiki/"data/media/mediawrite/sample.png").exists()
                print("PASS configured discovery without grant, metadata mirror and scope challenge before side effects",flush=True)
                def monitoring_rows():
                    paths=list(state.glob("monitor-????-??-??.txt"))
                    assert paths
                    for p in paths: assert p.stat().st_mode&0o777==0o600
                    raw="\n".join(p.read_text() for p in paths)
                    for secret_value in (token,native,SECRET,"https://files.example.com/signed","mediawrite:sample.png"):
                        assert secret_value not in raw
                    rows=[json.loads(line) for line in raw.splitlines() if line.strip()]
                    assert all(set(r)=={"ts","method","tool","outcome","http","in","out","ms","media_in","media_out","guard_hits","hold_ms"} for r in rows)
                    return rows
                records=monitoring_rows()
                assert any(r["method"]=="initialize" and r["outcome"]=="ok" and r["in"]>0 and r["out"]>0 for r in records)
                assert any(r["method"]=="notifications/initialized" and r["http"]==202 and r["out"]==0 for r in records)
                assert any(r["tool"]=="core_uploadMediaFile" and r["outcome"]=="tool_error" for r in records)
                assert all(r["http"]!=401 for r in records), "unauthenticated requests must not create audit records"
                print("PASS authenticated MCP audit records, error classification and secret redaction",flush=True)
                # Read-only mixed HTTP load on the disposable fixture, not production.
                # Independent openers per client avoid shared cookie jars/session locks.
                # Deliberately keep this profile small and bounded; no external URLs.
                if os.environ.get("MCP_HTTP_LOAD_TEST")=="1":
                    import math
                    load_setting=state/"monitor-retention.txt"
                    assert not load_setting.exists() and not load_setting.is_symlink()
                    original_pages={p:hashlib.sha256(p.read_bytes()).hexdigest() for p in
                                    (wiki/"data/pages/nodered.txt",wiki/"data/pages/secret/private.txt",wiki/"conf/acl.auth.php")}
                    def count_reads():
                        return sum(r["method"]=="tools/call" and r["tool"]=="core_getPage"
                                   for r in monitoring_rows())
                    def quantile(values,p):
                        ordered=sorted(values)
                        return round(ordered[max(0,math.ceil(p*len(ordered))-1)],3)
                    def timing(values):
                        return {"p50_ms":quantile(values,.5),"p95_ms":quantile(values,.95),
                                "p99_ms":quantile(values,.99),"max_ms":round(max(values),3)}
                    def new_opener(browser=False):
                        handlers=[NoRedirect(),urllib.request.HTTPSHandler(context=ctx)]
                        if browser:handlers.append(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                        return urllib.request.build_opener(*handlers)
                    def mcp_client(index,barrier):
                        client=new_opener()
                        elapsed=[]
                        barrier.wait(timeout=30)
                        for n in range(24):
                            denied=(n%6==0)
                            page_id="secret:private" if denied else "nodered"
                            payload=json.dumps({"jsonrpc":"2.0","id":index*100+n,
                                "method":"tools/call","params":{"name":"core_getPage","arguments":{"page":page_id}}}).encode()
                            request=urllib.request.Request(MCP,payload,{"Authorization":"Bearer "+token,
                                "Content-Type":"application/json"})
                            started=time.perf_counter()
                            with client.open(request,timeout=30) as response:
                                assert response.status==200
                                reply=json.loads(response.read())
                            elapsed.append((time.perf_counter()-started)*1000)
                            assert reply.get("id")==index*100+n
                            if denied:
                                assert "error" in reply or reply.get("result",{}).get("isError") is True
                                assert "Forbidden fixture" not in json.dumps(reply)
                            else:
                                assert "Original content" in result(reply)
                        return elapsed
                    def browser_client(barrier):
                        client=new_opener(True)
                        data=urllib.parse.urlencode({"id":"start","do":"login","u":USER,"p":PASSWORD}).encode()
                        try:
                            with client.open(urllib.request.Request(BASE+"/doku.php",data),timeout=30) as response:
                                assert response.status==200
                        except urllib.error.HTTPError as error:
                            assert error.code in (302,303)
                            error.close()
                        elapsed=[]
                        barrier.wait(timeout=30)
                        for _ in range(12):
                            started=time.perf_counter()
                            with client.open(BASE+"/doku.php?id=nodered",timeout=30) as response:
                                assert response.status==200 and b"Original content" in response.read()
                            elapsed.append((time.perf_counter()-started)*1000)
                        return elapsed
                    def set_load_monitor(days):
                        # Test fixture only; same private setting format as the admin.
                        fd=os.open(load_setting,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
                        with os.fdopen(fd,"w") as f:f.write(str(days)+"\n")
                    try:
                        for workers in (1,4,8):
                            for enabled in (False,True):
                                load_setting.unlink(missing_ok=True)
                                set_load_monitor(30 if enabled else 0)
                                before=count_reads()
                                barrier=threading.Barrier(workers+1)
                                with ThreadPoolExecutor(max_workers=workers+1) as pool:
                                    mcp_futures=[pool.submit(mcp_client,n,barrier) for n in range(workers)]
                                    html_future=pool.submit(browser_client,barrier)
                                    latencies=[ms for future in mcp_futures for ms in future.result(timeout=90)]
                                    html=html_future.result(timeout=90)
                                after=count_reads()
                                expected=workers*24
                                assert len(latencies)==expected and len(html)==12
                                recorded=after-before
                                assert 0<=recorded<=expected
                                if enabled:
                                    assert expected-recorded<=expected//100, "Mixed load audit loss exceeds 1% fixture target"
                                else:
                                    assert recorded==0, "Disabled monitoring recorded MCP reads"
                                assert all(hashlib.sha256(p.read_bytes()).hexdigest()==digest for p,digest in original_pages.items())
                                print("PASS mixed HTTPS load "+json.dumps({"workers":workers,"monitoring":enabled,
                                    "mcp_requests":expected,"html_requests":len(html),"expected_acl_denials":workers*4,
                                    "unexpected_errors":0,"audit_records":recorded,"mcp":timing(latencies),"html":timing(html)},
                                    sort_keys=True),flush=True)
                    finally:
                        load_setting.unlink(missing_ok=True)
                    print("PASS mixed load ACL/content integrity and monitoring comparison",flush=True)
                public=result(tool("core_getMediaInfo",{"media":"mediaopen:sample.txt","hash":True},token))
                assert public["id"]=="mediaopen:sample.txt"
                assert public["size"]==len(b"fixture-media-allowed")
                assert public["hash"]==hashlib.md5(b"fixture-media-allowed").hexdigest()
                listing=result(tool("core_listMedia",{"namespace":"mediaopen","depth":1},token))
                assert any(item["id"]=="mediaopen:sample.txt" for item in listing)
                rejected(tool("core_getMediaInfo",{"media":"secret:hidden.txt"},token),"media namespace ACL overrides matching page grant")
                denied_listing=tool("core_listMedia",{"namespace":"secret","depth":1},token)
                if denied_listing.get("result",{}).get("isError") is False:
                    assert not result(denied_listing), "Restricted media namespace leaked metadata"
                else:
                    rejected(denied_listing,"restricted media list denied")
                root_listing=result(tool("core_listMedia",{"namespace":"","depth":3},token))
                assert not any(item["id"].startswith("secret:") for item in root_listing)
                search=result(tool("core_searchMedia",{"query":".TXT","namespace":"mediaopen","depth":1,"limit":1},token))
                assert search["total"]==2 and search["items"][0]["id"]=="mediaopen:large.txt"
                search_next=result(tool("core_searchMedia",{"query":".txt","namespace":"mediaopen","depth":1,"limit":1,"offset":1},token))
                assert search_next["items"][0]["id"]=="mediaopen:sample.txt"
                hidden=result(tool("core_searchMedia",{"query":"hidden.txt","depth":3},token))
                assert hidden["total"]==0 and hidden["items"]==[]
                rejected(tool("core_searchMedia",{"query":".*","depth":3},token),"media search regex denied")
                print("PASS literal media search pagination and ACL",flush=True)
                inventory=result(tool("core_getMediaInventory",{"namespace":"mediaopen","depth":1},token))
                assert inventory["count"]==len(listing) and inventory["bytes"]==sum(x["size"] for x in listing)
                assert inventory["coverage"]=="native_acl_visible_listing"
                assert sum(x["bytes"] for x in inventory["by_extension"])==inventory["bytes"]
                root_inventory=result(tool("core_getMediaInventory",{"depth":3},token))
                assert root_inventory["count"]==len(root_listing) and root_inventory["bytes"]==sum(x["size"] for x in root_listing)
                assert not any(x["namespace"].startswith("secret") for x in root_inventory["by_namespace"])
                rejected(tool("core_getMediaInventory",{"depth":4},token),"inventory depth denied")
                print("PASS inventory counts and native media ACL",flush=True)
                binary=result(tool("core_getMedia",{"media":"mediaopen:sample.txt"},token))
                assert binary["id"]=="mediaopen:sample.txt" and binary["revision"]==public["revision"]
                assert binary["encoding"]=="base64" and binary["size"]==len(b"fixture-media-allowed")
                assert base64.b64decode(binary["data"],validate=True)==b"fixture-media-allowed"
                assert binary["sha256"]==hashlib.sha256(b"fixture-media-allowed").hexdigest()
                png=(wiki/"data/media/mediaopen/binary.png").read_bytes()
                png_result=result(tool("core_getMedia",{"media":"mediaopen:binary.png"},token))
                assert base64.b64decode(png_result["data"],validate=True)==png
                assert png_result["sha256"]==hashlib.sha256(png).hexdigest()
                rejected(tool("core_getMedia",{"media":"secret:hidden.txt"},token),"binary read respects media namespace ACL")
                rejected(tool("core_getMedia",{"media":"mediaopen:large.txt"},token),"oversized binary read denied")
                assert result(tool("core_getMediaUsage",{"media":"mediaopen:sample.txt"},token))==[]
                rejected(tool("core_getMediaUsage",{"media":"secret:hidden.txt"},token),"media references ACL")
                rejected(tool("core_getMediaHistory",{"media":"secret:hidden.txt"},token),"media history ACL")
                # Seed a real media changelog through the native API in this disposable wiki.
                # Mort disables txt uploads by default; use valid distinct PNGs.
                import struct,zlib
                def fixture_png(rgb):
                    def chunk(kind,data):
                        return struct.pack(">I",len(data))+kind+data+struct.pack(">I",zlib.crc32(kind+data)&0xffffffff)
                    return bytes.fromhex("89504e470d0a1a0a")+chunk(b"IHDR",struct.pack(">IIBBBBB",1,1,8,2,0,0,0))+chunk(b"IDAT",zlib.compress(bytes([0,*rgb])))+chunk(b"IEND",b"")
                hid="mediahistory:fixture.png"
                first=fixture_png((255,0,0))
                second=fixture_png((0,0,255))
                assert result(tool("core_saveMedia",{"media":hid,"base64":base64.b64encode(first).decode(),"overwrite":False},native,UPSTREAM)) in (1,"1",True)
                original=result(tool("core_getMediaInfo",{"media":hid},token))
                time.sleep(1.1)
                assert result(tool("core_saveMedia",{"media":hid,"base64":base64.b64encode(second).decode(),"overwrite":True},native,UPSTREAM)) in (1,"1",True)
                history=result(tool("core_getMediaHistory",{"media":hid},token))
                assert len(history)>=2 and all(set(h)=={"id","revision","type","sizechange"} for h in history)
                old=result(tool("core_getMedia",{"media":hid,"rev":original["revision"]},token))
                assert base64.b64decode(old["data"],validate=True)==first
                assert base64.b64decode(result(tool("core_getMedia",{"media":hid},token))["data"],validate=True)==second
                rejected(tool("core_saveMedia",{"media":hid,"base64":base64.b64encode(first).decode(),"overwrite":True},token),"media mutation denied through OAuth")
                print("PASS inline media bytes, SHA-256, native history and privacy projection",flush=True)
                rejected(tool("core_deleteMedia",{"media":"mediaopen:sample.txt"},token),"direct media deletion denied")
                print("PASS native media metadata, discovery and namespace ACL",flush=True)
                # Independent OAuth consent for mutations, without page-write scope.
                # Native bearer calls may have replaced the cookie session. Use
                # a fresh ordinary wiki browser login for the separate consent.
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                login=req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                assert login[0] in (200,302,303)
                # Explicit base-only token: no grandfathered media access. Discovery
                # is still available and the challenge requests the missing grant.
                lv=secrets.token_urlsafe(64)
                lq={**q,"scope":"wiki:read","state":secrets.token_hex(24),
                    "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(lv.encode()).digest()).decode().rstrip("=")}
                lc=status(req(url(lq)),200,"base-only OAuth consent")
                lcsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',lc[2]).group(1).decode()
                lg=status(req(url(lq),{"csrf":lcsrf,"approve":"yes"}),302,"base-only OAuth grant")
                lcode=urllib.parse.parse_qs(urllib.parse.urlparse(lg[1]["Location"]).query)["code"][0]
                lt=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":CLIENT,
                    "client_secret":SECRET,"redirect_uri":CALLBACK,"code":lcode,"code_verifier":lv,"resource":MCP}),200,"base-only access token"))["access_token"]
                assert result(tool("core_getAccessStatus",token=lt))["granted_scopes"]==["wiki:read"]
                assert result(tool("core_getPage",{"page":"nodered"},lt))
                ld=tool("core_getMedia",{"media":"mediaopen:sample.txt"},lt)
                assert ld["result"]["isError"] and "wiki:media:read" in ld["result"]["_meta"]["mcp/www_authenticate"][0]
                # Discovery must complete even before the separate media grant.
                # This resource is a fixed UI bundle, never wiki data.
                boot=js(status(rpc(MCP,"initialize",{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"base-only-discovery","version":"1"}},lt),200,"base-only initialize"))
                assert "resources" in boot["result"]["capabilities"]
                status(rpc(MCP,"notifications/initialized",token=lt,id=None),202,"base-only initialized")
                assert {"core_getMedia","core_uploadMediaFile","core_getAccessStatus"}<={d["name"] for d in js(status(rpc(MCP,"tools/list",token=lt),200,"base-only tools discovery"))["result"]["tools"]}
                br=js(status(rpc(MCP,"resources/list",token=lt),200,"base-only resource discovery"))["result"]["resources"]
                assert [r["uri"] for r in br]==["ui://mcpoauth/media-picker.html"]
                template=js(status(rpc(MCP,"resources/read",{"uri":br[0]["uri"]},lt),200,"base-only static UI discovery"))["result"]["contents"][0]
                assert template["text"]==(ROOT/"src/media-picker.html").read_text()
                assert "error" in js(rpc(MCP,"resources/read",{"uri":"file:///etc/passwd"},lt))
                blocked_picker=tool("core_openMediaPicker",token=lt)
                assert blocked_picker["result"]["isError"] and "wiki:media:read" in blocked_picker["result"]["_meta"]["mcp/www_authenticate"][0]
                blocked_write=tool("core_uploadMediaFile",{"media":"mediawrite:sample.png","file":{"file_id":"fixture","download_url":"https://files.example.com/signed"}},lt)
                assert blocked_write["result"]["isError"] and "wiki:media:write" in blocked_write["result"]["_meta"]["mcp/www_authenticate"][0]
                assert not (wiki/"data/media/mediawrite/sample.png").exists()
                print("PASS base-only discovery of static template without any media data read or write grant",flush=True)
                mv=secrets.token_urlsafe(64)
                mq={**q,"scope":"wiki:read wiki:media:read wiki:media:write","state":secrets.token_hex(24),
                    "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(mv.encode()).digest()).decode().rstrip("=")}
                mcons=status(req(url(mq)),200,"dedicated media OAuth consent")
                mcsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',mcons[2]).group(1).decode()
                mgrant=status(req(url(mq),{"csrf":mcsrf,"approve":"yes"}),302,"media OAuth authorization")
                mcode=urllib.parse.parse_qs(urllib.parse.urlparse(mgrant[1]["Location"]).query)["code"][0]
                mt=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":CLIENT,
                    "client_secret":SECRET,"redirect_uri":CALLBACK,"code":mcode,"code_verifier":mv,"resource":MCP}),200,"media OAuth token"))["access_token"]
                mtools=js(status(rpc(MCP,"tools/list",token=mt),200,"media mutation discovery"))["result"]["tools"]
                mnames={t["name"] for t in mtools}
                assert {"core_uploadMedia","core_replaceMedia","core_deleteMedia","core_restoreMedia"}<=mnames
                assert {"core_savePage","core_appendPage"}<=mnames
                assert not ({"core_saveMedia","plugin_mcpoauth_executeMediaIntent"} & mnames)
                ma=result(tool("core_getAccessStatus",token=mt))
                assert set(ma["granted_scopes"])=={"wiki:read","wiki:media:read","wiki:media:write"} and ma["file_upload_authorized"]
                denied_page=tool("core_savePage",{"page":"nodered","text":"must not write","expected_revision":0,"expected_hash":""},mt)
                assert denied_page["result"]["isError"] and "wiki:write" in denied_page["result"]["_meta"]["mcp/www_authenticate"][0]
                assert "Original content" in result(tool("core_getPage",{"page":"nodered"},mt))
                assert {"core_uploadMediaFile","core_replaceMediaFile","core_getMediaDigest","core_getMediaDownloadLink","core_probeMediaFile"}<=mnames
                probe=result(tool("core_probeMediaFile",{"file":{"file_id":"file_fixture","download_url":"https://unconfigured.example.com/signed?token=fixture-only"}},token))
                assert probe=={"host":"unconfigured.example.com","configured":False,"fetched":False}
                probe=result(tool("core_probeMediaFile",{"file":{"file_id":"file_fixture","download_url":"https://files.example.com/signed?token=fixture-only"}},token))
                assert probe=={"host":"files.example.com","configured":True,"fetched":False}
                rejected(tool("core_probeMediaFile",{"file":{"file_id":"file_fixture","download_url":"https://127.0.0.1/private"}},token),"origin probe rejects literal IP")
                assert "core_inspectMediaFile" in mnames
                inspector=next(t for t in mtools if t["name"]=="core_inspectMediaFile")
                assert inspector["_meta"]["openai/fileParams"]==["file"]
                sensitive="synthetic-sensitive-value"
                descriptor={"download_url":"https://files.example.com/signed?token="+sensitive,"file_id":"file_fixture",
                            "file_name":sensitive,"mime_type":"image/png","extra_"+sensitive:sensitive}
                diagnostic=result(tool("core_inspectMediaFile",{"file":descriptor},token))
                assert diagnostic["diagnostic_version"]==2 and diagnostic["fetched"] is False
                shape=diagnostic["shape"]
                assert shape["type"]=="object" and shape["fields"]["download_url"]=="string"
                assert shape["file_id_valid"] and shape["unknown_fields_present"] and not shape["strict_descriptor_shape_valid"]
                assert sensitive not in json.dumps(diagnostic) and "file_fixture" not in json.dumps(diagnostic) and "https://" not in json.dumps(diagnostic)
                del descriptor["extra_"+sensitive]
                assert result(tool("core_inspectMediaFile",{"file":descriptor},token))["shape"]["strict_descriptor_shape_valid"]
                camel=result(tool("core_inspectMediaFile",{"file":[{"downloadUrl":sensitive,"fileId":sensitive}]},token))
                assert camel["shape"]["first_item"]["fields"]=={"downloadUrl":"string","fileId":"string"}
                nested=result(tool("core_inspectMediaFile",{"file":json.dumps({"file":{"download_url":sensitive}})},token))
                assert nested["shape"]["json_string_shape"]["file_shape"]["fields"]["download_url"]=="string"
                assert sensitive not in json.dumps(camel) and sensitive not in json.dumps(nested)
                rejected(tool("core_uploadMediaFile",{"media":"mediawrite:sample.png","file":[descriptor]},mt),"shape inspection cannot loosen upload validation")
                print("PASS redacted attachment shape diagnostics without URL, IDs or arbitrary keys",flush=True)
                for opaque_id in ("", "opaque:provider/file.id=+", "x"*1024):
                    opaque={"file_id":opaque_id,"download_url":"https://files.example.com/signed?fixture=secret"}
                    flags=result(tool("core_inspectMediaFile",{"file":opaque},token))["shape"]
                    assert flags["file_id_valid"] and not flags["file_id_legacy_format"] and flags["strict_descriptor_shape_valid"]
                    assert result(tool("core_probeMediaFile",{"file":opaque},token))=={"host":"files.example.com","configured":True,"fetched":False}
                rejected(tool("core_probeMediaFile",{"file":{"file_id":"x"*8193,"download_url":"https://files.example.com/signed"}},token),"oversized provider metadata denied")
                print("PASS opaque provider IDs accepted without changing origin validation",flush=True)
                bare=result(tool("core_probeMediaFile",{"file":"file_fixture"},token))
                assert bare=={"received":"file_id_only","configured":False,"fetched":False,"next":"open_media_picker"}
                rejected(tool("core_probeMediaFile",{"file":"https://files.example.com/signed"},token),"bare URL cannot become file import")
                pick=js(status(rpc(MCP,"tools/call",{"name":"core_openMediaPicker","arguments":{}},token),200,"open picker read only"))["result"]
                assert pick["structuredContent"]["writeConfigured"] is False
                assert pick["structuredContent"]["streamMaxBytes"]==0
                resources=js(status(rpc(MCP,"resources/list",token=token),200,"picker resource list"))["result"]["resources"]
                assert [r["uri"] for r in resources]==["ui://mcpoauth/media-picker.html"]
                resource=js(status(rpc(MCP,"resources/read",{"uri":"ui://mcpoauth/media-picker.html"},token),200,"picker resource read"))["result"]["contents"][0]
                assert "selectFiles" in resource["text"] and "getFileDownloadUrl" in resource["text"] and "core_pickerUploadMediaFile" in resource["text"]
                assert resource["_meta"]["ui"]["csp"]=={"connectDomains":[],"resourceDomains":[]}
                assert "error" in js(rpc(MCP,"resources/read",{"uri":"file:///etc/passwd"},token))
                pickprobe=result(tool("core_pickerProbeMediaFile",{"file":{"file_id":"file_fixture","download_url":"https://files.example.com/signed"}},token))
                assert pickprobe=={"host":"files.example.com","configured":True,"fetched":False}
                rejected(tool("core_pickerUploadMediaFile",{"media":"mediawrite:sample.png","file":{"file_id":"file_fixture","download_url":"https://files.example.com/signed"}},token),"picker read scope cannot upload")
                assert "core_pickerUploadMediaFile" in mnames and "core_pickerReplaceMediaFile" in mnames
                for picker_name in ("core_pickerProbeMediaFile","core_pickerUploadMediaFile","core_pickerReplaceMediaFile"):
                    descriptor=next(t for t in mtools if t["name"]==picker_name)
                    assert descriptor["_meta"]["ui"]["visibility"]==["app"] and "openai/fileParams" not in descriptor["_meta"]
                print("PASS no-network file origin probe and authorized picker fallback",flush=True)
                for name in ("core_uploadMediaFile","core_replaceMediaFile"):
                    ftool=next(t for t in mtools if t["name"]==name)
                    assert ftool["_meta"]["openai/fileParams"]==["file"]
                    fs=ftool["inputSchema"]["properties"]["file"]
                    assert set(fs["properties"])=={"download_url","file_id","mime_type","file_name"} and set(fs["required"])=={"download_url","file_id"}
                rejected(tool("core_uploadMediaFile",{"media":"mediawrite:sample.png","file":{"file_id":"file_123","download_url":"https://127.0.0.1/secret"}},mt),"attachment URL allowlist enforced")
                digest=result(tool("core_getMediaDigest",{"media":"mediaopen:large.txt"},mt))
                assert digest["size"]==65537 and digest["sha256"]==hashlib.sha256(b"x"*65537).hexdigest()
                rejected(tool("core_getMediaDigest",{"media":"secret:hidden.txt"},mt),"media digest ACL")
                assert "core_auditMedia" in mnames
                # Create a second readable fixture only after existing listing/search tests.
                (wiki/"data/media/mediaopen/audit-copy.txt").write_bytes(b"fixture-media-allowed")
                audit=result(tool("core_auditMedia",{"media_ids":["mediaopen:sample.txt","mediaopen:audit-copy.txt","secret:hidden.txt"],"mode":"duplicates"},mt))
                assert not audit["complete"] and audit["items"][2]["status"]=="unavailable"
                assert len(audit["duplicate_groups"])==1 and audit["duplicate_groups"][0]["sha256"]==hashlib.sha256(b"fixture-media-allowed").hexdigest()
                assert {x["id"] for x in audit["duplicate_groups"][0]["members"]}=={"mediaopen:sample.txt","mediaopen:audit-copy.txt"}
                refs=result(tool("core_auditMedia",{"media_ids":["mediaopen:sample.txt","secret:hidden.txt"],"mode":"references"},mt))
                assert refs["items"][0]["reference_state"]=="no_visible_indexed_references" and refs["items"][1]["status"]=="unavailable"
                rejected(tool("core_auditMedia",{"media_ids":["mediaopen:sample.txt"],"mode":"delete"},mt),"audit mutation mode denied")
                print("PASS bounded native SHA-256 duplicate audit and visible references ACL",flush=True)
                link=result(tool("core_getMediaDownloadLink",{"media":"mediaopen:large.txt"},mt))
                assert link["requires_wiki_login"] and link["size"]==65537
                assert urllib.parse.urlsplit(link["url"]).path=="/lib/exe/fetch.php"
                assert urllib.parse.parse_qs(urllib.parse.urlsplit(link["url"]).query)["media"]==["mediaopen:large.txt"]
                rejected(tool("core_getMediaDownloadLink",{"media":"secret:hidden.txt"},mt),"media link ACL")
                export=tool("core_pickerExportMedia",{"media":"mediaopen:large.txt"},mt)["result"]
                assert export["isError"] is False and "data" not in export["content"][0]["text"] and "structuredContent" not in export
                private=export["_meta"]["attachment"]
                assert base64.b64decode(private["data"])==b"x"*65537 and private["sha256"]==digest["sha256"]
                ed=next(t for t in mtools if t["name"]=="core_pickerExportMedia")
                assert ed["_meta"]["ui"]["visibility"]==["app"]
                rejected(tool("core_pickerExportMedia",{"media":"secret:hidden.txt"},mt),"private export ACL")
                # Guarded export is larger only with the configured finite memory budget.
                (wiki/"data/media/mediaopen/export-large.txt").write_bytes(b"e"*(2*1048576))
                (wiki/"data/media/mediaopen/export-over.txt").write_bytes(b"o"*(4*1048576+1))
                est=result(tool("core_getAccessStatus",token=mt))
                assert est["picker_guarded_export_available"] and est["picker_export_max_bytes"]==4*1048576
                extended_export=tool("core_pickerExportMedia",{"media":"mediaopen:export-large.txt"},mt)["result"]
                assert extended_export["isError"] is False and "structuredContent" not in extended_export
                private=extended_export["_meta"]["attachment"]
                assert private["size"]==2*1048576 and base64.b64decode(private["data"])==b"e"*(2*1048576)
                assert private["sha256"]==hashlib.sha256(b"e"*(2*1048576)).hexdigest()
                rejected(tool("core_pickerExportMedia",{"media":"mediaopen:export-over.txt"},mt),"guarded export hard bound")
                rejected(tool("plugin_mcpoauth_mediaExport",{"media":"mediaopen:export-large.txt"},mt),"native export not exposed through OAuth")
                print("PASS private export bytes, digest and scope/ACL separation",flush=True)
                print("PASS guarded 2 MiB private export and 4 MiB bound",flush=True)
                print("PASS file input descriptor, blocked external URL, large digest and ACL-aware browser link",flush=True)
                if attachment is not None:
                    batch_ids=["mediawrite:batch-a.png","mediawrite:batch-b.png"]
                    def batch_file(path):
                        return {"file_id":"fixture","download_url":"https://files.example.com"+path}
                    batch_args={"media_ids":batch_ids,"files":[batch_file("/large.png"),batch_file("/replacement.png")]}
                    batch_desc=next(t for t in mtools if t["name"]=="core_uploadMediaFiles")
                    assert batch_desc["_meta"]["openai/fileParams"]==["files"]
                    assert set(batch_desc["inputSchema"]["properties"]["files"]["items"]["required"])=={"download_url","file_id"}
                    rejected(tool("core_uploadMediaFiles",batch_args,token),"batch requires media write")
                    rejected(tool("core_uploadMediaFiles",{**batch_args,"media_ids":[batch_ids[0],"mediawrite:unlisted.png"]},mt),"batch preflight rejects unlisted destination")
                    assert not (wiki/"data/media/mediawrite/batch-a.png").exists()
                    batch_result=result(tool("core_uploadMediaFiles",batch_args,mt))
                    assert batch_result["complete"] and [x["status"] for x in batch_result["items"]]==["confirmed","confirmed"]
                    assert (wiki/"data/media/mediawrite/batch-a.png").read_bytes()==attachment.first
                    assert (wiki/"data/media/mediawrite/batch-b.png").read_bytes()==attachment.second
                    preflight=result(tool("core_preflightMediaUpload",{"media":"mediawrite:batch-c.png"},mt))
                    assert preflight["ready"] and not (wiki/"data/media/mediawrite/batch-c.png").exists()
                    rejected(tool("core_preflightMediaUpload",{"media":batch_ids[0]},mt),"preflight rejects existing destination")
                    rejected(tool("core_preflightMediaUpload",{"media":"secret:forbidden.png"},mt),"preflight native ACL")
                    strict={"media_ids":["mediawrite:batch-c.png",batch_ids[0]],"files":[batch_file("/large.png"),batch_file("/large.png")],"strict_preflight":True}
                    rejected(tool("core_uploadMediaFiles",strict,mt),"strict batch preflight rejects collision before any write")
                    assert not (wiki/"data/media/mediawrite/batch-c.png").exists()
                    partial_args={"media_ids":[batch_ids[0],"mediawrite:batch-c.png"],"files":[batch_file("/large.png"),batch_file("/large.png")]}
                    partial=tool("core_uploadMediaFiles",partial_args,mt)
                    assert partial["result"]["isError"]
                    partial_data=json.loads(partial["result"]["content"][0]["text"])
                    assert [x["status"] for x in partial_data["items"]]==["unconfirmed","not_attempted"]
                    assert not (wiki/"data/media/mediawrite/batch-c.png").exists()
                    mixed={"media_ids":["mediawrite:batch-c.png",batch_ids[0],"mediawrite:batch-d.png"],"files":[batch_file("/replacement.png"),batch_file("/large.png"),batch_file("/large.png")]}
                    partial=tool("core_uploadMediaFiles",mixed,mt)
                    assert partial["result"]["isError"]
                    partial_data=json.loads(partial["result"]["content"][0]["text"])
                    assert [x["status"] for x in partial_data["items"]]==["confirmed","unconfirmed","not_attempted"]
                    assert (wiki/"data/media/mediawrite/batch-c.png").read_bytes()==attachment.second
                    assert not (wiki/"data/media/mediawrite/batch-d.png").exists()
                    assert (wiki/"data/media/mediawrite/batch-a.png").read_bytes()==attachment.first
                    print("PASS non-atomic batch upload, preflight, ACL scope and stop-on-error with retained success",flush=True)
                    extid="mediawrite:extended.png"
                    extended=result(tool("core_uploadMediaFile",{"media":extid,"file":batch_file("/extended.png")},mt))
                    assert 8388608<extended["size"]<=12582912 and extended["sha256"]==hashlib.sha256(attachment.extended).hexdigest()
                    assert (wiki/"data/media/mediawrite/extended.png").read_bytes()==attachment.extended
                    assert result(tool("core_getMediaDigest",{"media":extid},mt))["sha256"]==extended["sha256"]
                    rejected(tool("core_pickerExportMedia",{"media":extid},mt),"private export size cap")
                    print("PASS extended binary upload above 8 MiB with finite PHP memory budget",flush=True)
                    lid="mediawrite:large_import.png"
                    lf=wiki/"data/media/mediawrite/large_import.png"
                    def from_file(path,host="files.example.com"):
                        return {"media":lid,"file":{"file_id":"opaque:provider/file.id=+","download_url":"https://"+host+path}}
                    rejected(tool("core_uploadMediaFile",from_file("/large.png","private.example.com"),mt),"private resolved address denied")
                    rejected(tool("core_uploadMediaFile",from_file("/redirect"),mt),"attachment redirect denied")
                    rejected(tool("core_uploadMediaFile",from_file("/oversize"),mt),"oversized HTTPS attachment denied")
                    assert not lf.exists()
                    large=result(tool("core_pickerUploadMediaFile",from_file("/large.png"),mt))
                    assert large["ok"] and large["size"]>65536 and lf.read_bytes()==attachment.first
                    assert large["sha256"]==hashlib.sha256(attachment.first).hexdigest()
                    time.sleep(1.1)
                    second_large=result(tool("core_pickerReplaceMediaFile",{**from_file("/replacement.png"),
                        "expected_revision":large["revision"],"expected_sha256":large["sha256"]},mt))
                    assert lf.read_bytes()==attachment.second and second_large["sha256"]==hashlib.sha256(attachment.second).hexdigest()
                    historical=result(tool("core_getMediaDigest",{"media":lid,"rev":large["revision"]},mt))
                    assert historical["sha256"]==large["sha256"]
                    rejected(tool("core_getMedia",{"media":lid},mt),"inline cap preserved for imported file")
                    time.sleep(1.1)
                    deleted_large=result(tool("core_deleteMedia",{"media":lid,"expected_revision":second_large["revision"],"expected_sha256":second_large["sha256"]},mt))
                    assert deleted_large["deleted"] and not lf.exists()
                    restored_large=result(tool("core_restoreMedia",{"media":lid,"source_revision":large["revision"],
                        "source_sha256":large["sha256"],"expected_revision":0,"expected_sha256":""},mt))
                    assert restored_large["ok"] and lf.read_bytes()==attachment.first
                    print("PASS real TLS fixture large upload/replace/digest/delete/restore and inline cap",flush=True)
                mid="mediawrite:sample.png"
                mfile=wiki/"data/media/mediawrite/sample.png"
                def upload_args(mid,data):
                    return {"media":mid,"base64":base64.b64encode(data).decode(),"sha256":hashlib.sha256(data).hexdigest()}
                def expect(m):
                    return {"expected_revision":m["revision"],"expected_sha256":m["sha256"]}
                a=upload_args(mid,first)
                rejected(tool("core_uploadMedia",a,token),"page scope cannot mutate media")
                rejected(tool("core_uploadMedia",upload_args("mediawrite:unlisted.png",first),mt),"media exact allowlist enforced")
                rejected(tool("core_uploadMedia",upload_args("secret:forbidden.png",first),mt),"media write namespace ACL enforced")
                rejected(tool("core_uploadMedia",upload_args("mediawrite:bad.png",b"not an image"),mt),"media MIME mismatch rejected")
                rejected(tool("core_uploadMedia",{**a,"sha256":"0"*64},mt),"media SHA-256 mismatch rejected")
                rejected(tool("plugin_mcpoauth_executeMediaIntent",{"nonce":"0"*64},mt),"internal intent not externally callable")
                direct=result(tool("plugin_mcpoauth_executeMediaIntent",{"nonce":"0"*64},native,UPSTREAM))
                assert direct=={"ok":False,"error":"invalid_media_intent"}
                with guard.open("r+b") as held:
                    fcntl.flock(held,fcntl.LOCK_SH|fcntl.LOCK_NB)
                    rejected(tool("core_uploadMedia",a,mt),"shared native guard denies concurrent mutation")
                    assert not mfile.exists()
                    fcntl.flock(held,fcntl.LOCK_UN)
                    fcntl.flock(held,fcntl.LOCK_EX|fcntl.LOCK_NB)
                    blocked=status(rpc(UPSTREAM,"tools/list",token=native),503,"native API blocked during exclusive media mutation")
                    assert js(blocked)=={"error":"media_guard_busy"} and blocked[1]["Retry-After"]=="5"
                    blocked=status(req(BASE+"/doku.php?id=nodered"),503,"web UI JSON for non-browser request")
                    assert js(blocked)=={"error":"media_guard_busy"}
                    friendly=status(req(BASE+"/doku.php?id=nodered",accept="text/html"),503,"browser receives friendly busy page")
                    assert "dočasně obsazená".encode() in friendly[2] and friendly[1]["Retry-After"]=="5"
                    blocked=status(rpc(MCP,"tools/list",token=mt),503,"OAuth proxy preserves native busy status")
                    assert js(blocked)=={"error":"media_guard_busy"}
                    timer=threading.Timer(.25,lambda:fcntl.flock(held,fcntl.LOCK_UN))
                    timer.start()
                    status(req(BASE+"/doku.php?id=nodered"),200,"short exclusive contention clears without HTTP 503")
                    timer.join()
                # Acquire contention only after version/discovery checks have passed.
                # A guard held from the start would never exercise the local catches.
                for name,args,native_name in (
                    ("core_searchMedia",{"query":"sample","namespace":"mediawrite"},"core_listMedia"),
                    ("core_getMediaInventory",{"namespace":"mediawrite"},"core_listMedia"),
                    ("core_getMediaHistory",{"media":mid},"core_getMediaHistory"),
                    ("core_getMedia",{"media":mid},"core_getMediaInfo"),
                    ("core_getMediaDownloadLink",{"media":mid},"core_getMediaInfo"),
                    ("core_getMediaDigest",{"media":mid},"plugin_mcpoauth_mediaDigest"),
                    ("core_pickerExportMedia",{"media":mid},"plugin_mcpoauth_mediaExport"),
                ):
                    with guard.open("r+b") as held:
                        hit=[]
                        def hold_for_read(called):
                            if called==native_name and not hit:
                                fcntl.flock(held,fcntl.LOCK_EX|fcntl.LOCK_NB)
                                hit.append(called)
                        before=len(monitoring_rows())
                        Proxy.native_read_hook=hold_for_read
                        try:
                            blocked=status(rpc(MCP,"tools/call",{"name":name,"arguments":args},mt),503,
                                           "late native contention: "+name)
                            assert hit==[native_name] and js(blocked)=={"error":"media_guard_busy"}
                            assert blocked[1]["Retry-After"]=="5"
                        finally:
                            Proxy.native_read_hook=None
                            fcntl.flock(held,fcntl.LOCK_UN)
                        rows=monitoring_rows()[before:]
                        assert any(row["tool"]==name and row["outcome"]=="guard_busy" and row["http"]==503 for row in rows), rows
                # Release a competing native reader only after the actual
                # mutation dispatch, proving the exclusive conversion retries.
                with guard.open("r+b") as held:
                    fcntl.flock(held,fcntl.LOCK_SH|fcntl.LOCK_NB)
                    timers=[]
                    def release_reader(nonce):
                        timer=threading.Timer(.35,lambda:fcntl.flock(held,fcntl.LOCK_UN))
                        timers.append(timer);timer.start()
                    Proxy.native_intent_hook=release_reader
                    try: created=result(tool("core_uploadMedia",a,mt))
                    finally:
                        Proxy.native_intent_hook=None
                        for timer in timers:timer.join()
                    assert len(timers)==1
                    print("PASS bounded exclusive conversion retries acquisition without replaying mutation",flush=True)
                assert created["ok"] and mfile.read_bytes()==first and created["sha256"]==a["sha256"]
                rejected(tool("core_uploadMedia",upload_args(mid,second),mt),"media creation cannot overwrite")
                assert mfile.read_bytes()==first
                time.sleep(1.1)
                rejected(tool("core_replaceMedia",{**upload_args(mid,second),**expect(created),"expected_sha256":"0"*64},mt),"wrong media precondition rejected")
                replaced=result(tool("core_replaceMedia",{**upload_args(mid,second),**expect(created)},mt))
                assert replaced["ok"] and replaced["revision"]>created["revision"] and mfile.read_bytes()==second
                rejected(tool("core_replaceMedia",{**a,**expect(created)},mt),"stale media revision rejected")
                assert base64.b64decode(result(tool("core_getMedia",{"media":mid,"rev":created["revision"]},mt))["data"])==first
                time.sleep(1.1)
                restored=result(tool("core_restoreMedia",{"media":mid,"source_revision":created["revision"],"source_sha256":created["sha256"],**expect(replaced)},mt))
                assert restored["ok"] and mfile.read_bytes()==first and restored["revision"]>replaced["revision"]
                limited=result(tool("core_uploadMedia",upload_args("mediaupload:limited.png",first),mt))
                rejected(tool("core_deleteMedia",{"media":"mediaupload:limited.png",**expect(limited)},mt),"upload ACL cannot delete media")
                # Directly seeded hidden page deliberately bypasses index update.
                hidden_page=wiki/"data/pages/secret/hidden_media_reference.txt"
                hidden_page.write_text("{{:mediawrite:sample.png}}\n")
                time.sleep(1.1)
                rejected(tool("core_deleteMedia",{"media":mid,**expect(restored)},mt),"unindexed hidden reference blocks media deletion")
                assert mfile.exists()
                hidden_page.unlink()
                hidden_page.write_text("~~INFO:datetime~~\n")
                dynamic_denied=tool("core_deleteMedia",{"media":mid,**expect(restored)},mt)
                rejected(dynamic_denied,"unreviewed dynamic syntax blocks deletion")
                assert "media_reference_check_incomplete" in json.dumps(dynamic_denied)
                assert "unreviewed_plugin" not in json.dumps(dynamic_denied) and "hidden_media_reference" not in json.dumps(dynamic_denied)
                assert "mcpoauth: media reference scan blocked reason=unreviewed_plugin plugin=info" in log.read_text(errors="replace")
                assert mfile.exists()
                hidden_page.unlink()
                deleted=result(tool("core_deleteMedia",{"media":mid,**expect(restored)},mt))
                assert deleted["ok"] and deleted["deleted"] and not mfile.exists()
                revived=result(tool("core_restoreMedia",{"media":mid,"source_revision":restored["revision"],"source_sha256":restored["sha256"],"expected_revision":0,"expected_sha256":""},mt))
                assert revived["ok"] and mfile.read_bytes()==first
                assert not list(state.glob("media-intent-*.json")) and not list(state.glob("media-stage-*"))
                print("PASS guarded media create, replace, delete, restore, reference protection and one-time intent cleanup",flush=True)
                # Same-extension copy/rename; source read is required independently.
                source=result(tool("core_getMediaDigest",{"media":"mediaopen:binary.png"},mt))
                copy_args={"media":"mediawrite:copy.png","source_media":"mediaopen:binary.png","source_revision":source["revision"],"source_sha256":source["sha256"]}
                rejected(tool("core_copyMedia",copy_args,token),"copy requires media write")
                rejected(tool("core_copyMedia",{**copy_args,"source_sha256":"0"*64},mt),"copy stale source digest")
                assert not (wiki/"data/media/mediawrite/copy.png").exists()
                copied=result(tool("core_copyMedia",copy_args,mt))
                assert copied["complete"] and copied["source_status"]=="unchanged" and copied["sha256"]==source["sha256"]
                assert (wiki/"data/media/mediawrite/copy.png").read_bytes()==(wiki/"data/media/mediaopen/binary.png").read_bytes()
                rejected(tool("core_copyMedia",copy_args,mt),"copy never overwrites")
                move_src="mediawrite:move-source.png";move_dst="mediawrite:move-target.png"
                ms=result(tool("core_uploadMedia",upload_args(move_src,first),mt))
                move_args={"media":move_dst,"source_media":move_src,"source_revision":ms["revision"],"source_sha256":ms["sha256"],"confirm":True}
                time.sleep(1.1)
                rejected(tool("core_moveMedia",{**move_args,"confirm":False},mt),"move requires explicit confirm")
                move_check={k:v for k,v in move_args.items() if k!="confirm"}
                # Keep an actual unreferencing WRAP page for the remainder of
                # all move/delete checks; exercise six aliases and header helper.
                wrap_page=wiki/"data/pages/secret/wrap_structure.txt"
                wrap_text="<WRAP group>\n\n==== Header ====\n\n<WRAP half column>\n\n<wrap hi>inline</wrap> <span hi>span</span> <inline hi>inline</inline>\n\n</WRAP>\n\n</WRAP>\n\n<div box>\n\nPlain text\n\n</div>\n\n<block box>\n\nPlain text\n\n</block>\n\n<WRAP clear/>\n"
                wrap_page.write_text(wrap_text)
                # Independent real parser check bypasses the literal-name
                # shortcut. Prove the allowed container calls do not hide a
                # parsed sibling media reference, even inside a hidden page.
                parser_test=tmp/"wrap-parser-check.php"
                parser_test.write_text("""<?php
ini_set('display_errors','stderr');
register_shutdown_function(static function() {if(($e=error_get_last())!==null && in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true)) fwrite(STDERR,'WRAP parser fatal: '.$e['message'].PHP_EOL);});
try {
define('DOKU_INC',$argv[1].'/'); define('NOSESSION',true);
$_SERVER['HTTP_HOST']='localhost:18443'; $_SERVER['DOCUMENT_ROOT']=$argv[1];
require DOKU_INC.'inc/init.php'; require_once DOKU_INC.'inc/parserutils.php';
$conf['maxseclevel']=6;
$ID='secret:wrap_structure';
require DOKU_PLUGIN.'mcpoauth/src/MediaMutation.php';
$method=new ReflectionMethod(\\DokuWikiMcpOAuth\\MediaMutation::class,'inspectInstructions');
$raw=file_get_contents($argv[2]); $nodes=p_get_instructions($raw);
$rc=new ReflectionClass(\\DokuWikiMcpOAuth\\ReferenceSyntax::class);
$verified=$rc->getMethod('verifiedWrap')->invoke(null);
if($verified!==true) {
    $details=[];
    foreach($rc->getConstant('WRAP_FILES') as $path=>[$size,$sha]) {
        $file=DOKU_PLUGIN.'wrap/'.$path;
        if(!is_file($file)||filesize($file)!==$size||hash_file('sha256',$file)!==$sha)
            $details[]=[$path,is_file($file)?filesize($file):null,is_file($file)?hash_file('sha256',$file):null];
    }
    throw new RuntimeException('pinned source verification failed '.json_encode($details));
}
// Regression: a double-escaped trim mask stripped trailing n/t from
// real attributes (e.g. "half column" became "half colum").
foreach(['half column','right','left','important','hi'] as $attr) {
    $call=['wrap_divwrap',[DOKU_LEXER_ENTER,$attr],DOKU_LEXER_ENTER,'<WRAP '.$attr.'>'];
    if(!\\DokuWikiMcpOAuth\\ReferenceSyntax::isReviewedWrapCall($call,$verified))
        throw new RuntimeException('valid attribute rejected: '.$attr);
    $call[1][1]=substr($attr,0,-1);
    if(\\DokuWikiMcpOAuth\\ReferenceSyntax::isReviewedWrapCall($call,$verified))
        throw new RuntimeException('altered attribute accepted: '.$attr);
}
$seen=[]; $walk=function($nodes) use (&$walk,&$seen,&$verified) {
    foreach($nodes as $node) {
        if(!is_array($node)) continue;
        if(($node[0]??null)==='plugin') {
            $seen[]=$node[1][0]??'';
            if(str_starts_with($node[1][0]??'','wrap_')&&!\\DokuWikiMcpOAuth\\ReferenceSyntax::isReviewedWrapCall($node[1],$verified))
                throw new RuntimeException('unexpected actual WRAP instruction '.json_encode($node[1]));
        }
        $walk($node);
    }
};
$walk($nodes);
foreach(['wrap_divwrap','wrap_spanwrap','wrap_span','wrap_spaninline','wrap_div','wrap_divblock','wrap_closesection'] as $name)
    if(!in_array($name,$seen,true)) throw new RuntimeException('missing actual instruction '.$name.'; seen='.implode(',',$seen));
$verified=null;
$method->invokeArgs(null,[$nodes,'secret:wrap_structure','mediawrite:move-source.png',&$verified]);
if($verified!==true) throw new RuntimeException('WRAP not verified');
$nodes=p_get_instructions("<WRAP box>\\n\\n<wrap hi>{{:mediawrite:move-source.png}}</wrap>\\n\\n</WRAP>\\n");
$verified=null;
try {
    $method->invokeArgs(null,[$nodes,'secret:wrap_structure','mediawrite:move-source.png',&$verified]);
    throw new RuntimeException('nested parsed reference missed');
} catch(\\DokuWikiMcpOAuth\\MediaMutationException $e) {
    if($e->getMessage()!=='media_in_use') throw $e;
}
$verified=null;
if(\\DokuWikiMcpOAuth\\ReferenceSyntax::isReviewedWrapCall(['wrap_unknown',[DOKU_LEXER_ENTER,''],DOKU_LEXER_ENTER,'<WRAP>'],$verified))
    throw new RuntimeException('unknown WRAP component accepted');
echo 'PASS real WRAP parser aliases and nested parsed reference protection';
} catch(Throwable $e) { fwrite(STDERR,'WRAP parser check failed: '.get_class($e).': '.$e->getMessage().PHP_EOL); exit(1); }
""")
                parser_run=subprocess.run(["php",str(parser_test),str(wiki),str(wrap_page)],text=True,capture_output=True,cwd=wiki)
                assert parser_run.returncode==0 and "PASS real WRAP parser aliases and nested parsed reference protection" in parser_run.stdout, (parser_run.returncode,parser_run.stdout[-2000:],parser_run.stderr[-2000:])
                print("PASS real WRAP parser aliases and nested parsed reference protection",flush=True)
                rejected(tool("core_preflightMediaMove",move_check,token),"move preflight requires media write")
                checked=result(tool("core_preflightMediaMove",move_check,mt))
                assert checked["ready"] and checked["source_revision"]==ms["revision"] and checked["source_sha256"]==ms["sha256"]
                assert (wiki/"data/media/mediawrite/move-source.png").read_bytes()==first
                assert not (wiki/"data/media/mediawrite/move-target.png").exists()
                # Read-only scalability fixture: never use production content.
                scan_dir=wiki/"data/pages/secret/mcpoauth_scan_fixture"
                scan_dir.mkdir()
                scan_samples=[]
                try:
                    for count in (100,500):
                        for i in range(len(list(scan_dir.glob("*.txt"))),count):
                            (scan_dir/("page_"+str(i)+".txt")).write_text("====== Synthetic fixture ======\nPlain reference-free syntax.\n")
                        started=time.monotonic()
                        checked=result(tool("core_preflightMediaMove",move_check,mt))
                        assert checked["ready"]
                        scan_samples.append({"additional_pages":count,"elapsed_ms":round((time.monotonic()-started)*1000,3)})
                    # A hidden oversized page must fail closed even if it has no
                    # literal reference, and must not reveal any path or syntax.
                    oversize=scan_dir/"oversize.txt"
                    oversize.write_bytes(b"x"*(1048576+1))
                    blocked=tool("core_preflightMediaMove",move_check,mt)
                    rejected(blocked,"oversized hidden page prevents destructive preflight")
                    assert "media_reference_check_incomplete" in json.dumps(blocked)
                    assert "oversize.txt" not in json.dumps(blocked)
                    oversize.unlink()
                    for i in range(500,5001):
                        (scan_dir/("page_"+str(i)+".txt")).write_text("fixture\n")
                    started=time.monotonic()
                    blocked=tool("core_preflightMediaMove",move_check,mt)
                    rejected(blocked,"reference scan budget exhausted safely")
                    assert "media_reference_check_incomplete" in json.dumps(blocked)
                    assert "mcpoauth_scan_fixture" not in json.dumps(blocked)
                    scan_samples.append({"additional_pages":5001,"elapsed_ms":round((time.monotonic()-started)*1000,3),"blocked":True})
                    assert (wiki/"data/media/mediawrite/move-source.png").read_bytes()==first
                    assert not (wiki/"data/media/mediawrite/move-target.png").exists()
                finally:shutil.rmtree(scan_dir)
                assert result(tool("core_preflightMediaMove",move_check,mt))["ready"]
                print("PASS reference scan scale and fail-closed recovery "+json.dumps(scan_samples),flush=True)
                # Alter one byte of an already-installed source file, keeping
                # size and plugin.info date. Hash validation must fail closed.
                wrap_helper=wrap/"helper.php";original_wrap_helper=wrap_helper.read_bytes()
                wrap_helper.write_bytes(original_wrap_helper.replace(b"Helper Component",b"Helper Xomponent",1))
                try:
                    assert wrap_helper.stat().st_size==len(original_wrap_helper) and wrap_helper.read_bytes()!=original_wrap_helper
                    bad_wrap=tool("core_preflightMediaMove",move_check,mt)
                    rejected(bad_wrap,"same-size modified WRAP source blocked")
                    assert "media_reference_check_incomplete" in json.dumps(bad_wrap)
                    assert (wiki/"data/media/mediawrite/move-source.png").read_bytes()==first
                    assert not (wiki/"data/media/mediawrite/move-target.png").exists()
                finally:
                    wrap_helper.write_bytes(original_wrap_helper)
                assert result(tool("core_preflightMediaMove",move_check,mt))["ready"]
                hidden_page.write_text("<WRAP box>\n\n<wrap hi>{{:mediawrite:move-source.png}}</wrap>\n\n</WRAP>\n")
                rejected(tool("core_preflightMediaMove",move_check,mt),"move preflight blocks hidden source reference")
                rejected(tool("core_moveMedia",move_args,mt),"move blocks hidden source reference")
                assert (wiki/"data/media/mediawrite/move-source.png").exists() and not (wiki/"data/media/mediawrite/move-target.png").exists()
                hidden_page.unlink()
                hidden_page.write_text("<WRAP box>\n\n~~INFO:datetime~~\n\n</WRAP>\n")
                blocked=tool("core_preflightMediaMove",move_check,mt)
                rejected(blocked,"move preflight blocks unreviewed dynamic syntax")
                assert "media_reference_check_incomplete" in json.dumps(blocked)
                assert "unreviewed_plugin" not in json.dumps(blocked)
                rejected(tool("core_moveMedia",move_args,mt),"move blocks unreviewed dynamic syntax")
                assert (wiki/"data/media/mediawrite/move-source.png").read_bytes()==first
                assert not (wiki/"data/media/mediawrite/move-target.png").exists()
                hidden_page.unlink()
                denied_move={"media":"mediawrite:move-denied.png","source_media":"mediaupload:limited.png","source_revision":limited["revision"],"source_sha256":limited["sha256"],"confirm":True}
                rejected(tool("core_preflightMediaMove",{k:v for k,v in denied_move.items() if k!="confirm"},mt),"move preflight requires native source deletion ACL")
                rejected(tool("core_moveMedia",denied_move,mt),"move requires native source deletion ACL")
                assert not (wiki/"data/media/mediawrite/move-denied.png").exists()
                moved=result(tool("core_moveMedia",move_args,mt))
                assert moved["complete"] and moved["source_status"]=="deleted" and moved["sha256"]==ms["sha256"]
                assert not (wiki/"data/media/mediawrite/move-source.png").exists() and (wiki/"data/media/mediawrite/move-target.png").read_bytes()==first
                assert result(tool("core_getMediaDigest",{"media":move_src,"rev":ms["revision"]},mt))["sha256"]==ms["sha256"]
                # Native Mort refuses a deleted current ID, but the OAuth
                # fallback must enumerate actual retained bytes without PII.
                rejected(tool("core_getMediaHistory",{"media":move_src},native,UPSTREAM),"native deleted history limitation")
                changes=wiki/"data/media_meta/mediawrite/move-source.png.changes"
                assert changes.is_file()
                before_log=changes.read_bytes()
                archive_history=result(tool("core_getMediaHistory",{"media":move_src},token))
                assert archive_history and all(set(h)=={"id","revision","type","sizechange"} and h["id"]==move_src for h in archive_history)
                assert [h["revision"] for h in archive_history]==[ms["revision"]]
                assert result(tool("core_getMediaHistory",{"media":move_src,"first":1},token))==archive_history
                assert result(tool("core_getMediaHistory",{"media":move_src,"first":2},token))==[]
                assert changes.read_bytes()==before_log
                # A competing shared holder permits native request acquisition
                # but denies exclusive upgrade inside the deleted-history fallback.
                # Trigger only at that fallback, not at discovery or live history.
                with guard.open("r+b") as held:
                    hit=[]
                    def hold_for_deleted_history(called):
                        if called=="plugin_mcpoauth_deletedMediaHistory" and not hit:
                            fcntl.flock(held,fcntl.LOCK_SH|fcntl.LOCK_NB)
                            hit.append(called)
                    before=len(monitoring_rows())
                    Proxy.native_read_hook=hold_for_deleted_history
                    try:
                        blocked=status(rpc(MCP,"tools/call",{"name":"core_getMediaHistory",
                            "arguments":{"media":move_src}},token),503,"archived history exclusive upgrade contention")
                        assert hit==["plugin_mcpoauth_deletedMediaHistory"]
                        assert js(blocked)=={"error":"media_guard_busy"} and blocked[1]["Retry-After"]=="5"
                    finally:
                        Proxy.native_read_hook=None
                        fcntl.flock(held,fcntl.LOCK_UN)
                    rows=monitoring_rows()[before:]
                    assert any(row["tool"]=="core_getMediaHistory" and row["outcome"]=="guard_busy" and row["http"]==503 for row in rows), rows
                assert changes.read_bytes()==before_log
                assert not (wiki/"data/media/mediawrite/move-source.png").exists()
                assert (wiki/"data/media/mediawrite/move-target.png").read_bytes()==first
                assert result(tool("core_getMediaHistory",{"media":move_src},token))==archive_history
                rejected(tool("core_getMediaHistory",{"media":"mediawrite:missing.png"},token),"unknown deleted media history denied")
                rejected(tool("plugin_mcpoauth_deletedMediaHistory",{"media":move_src},token),"private deleted history method denied through OAuth")
                # Revoke ACL after deletion; native fallback must deny access
                # even though its attic and changelog still exist.
                acl_file=wiki/"conf/acl.auth.php";original_acl=acl_file.read_bytes()
                try:
                    acl_file.write_bytes(original_acl.replace(b"mediawrite:* @mcp 16",b"mediawrite:* @mcp 0"))
                    rejected(tool("core_getMediaHistory",{"media":move_src},token),"deleted media history ACL denied")
                finally:
                    acl_file.write_bytes(original_acl)
                assert result(tool("core_getMediaHistory",{"media":move_src},token))==archive_history
                print("PASS deleted media history enumeration, pagination, privacy, no changelog writes and ACL denial",flush=True)
                assert not list(state.glob("media-intent-*.json")) and not list(state.glob("media-stream-stage-*"))
                print("PASS native same-extension copy, confirmed move, retained history, ACL and hidden reference denial with pinned WRAP page present",flush=True)
                # Older published versions do not recognize WRAP; remove fixture
                # before upgrade/rollback scenarios exercising their mutations.
                wrap_page.unlink()
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                assert "Original content" in result(tool("core_getPage",{"page":"nodered"},token))
                rejected(tool("core_getPage",{"page":"secret:private"},token),"wiki ACL enforced")
                page="playground:mcpoauth_fixture"
                args={"page":page,"text":"====== Test ======\nFirst version","expected_revision":0,"expected_hash":""}
                result(tool("core_savePage",args,token));print("PASS create test page",flush=True)
                info=result(tool("core_getPageInfo",{"page":page},token))
                assert len(info["hash"])==32
                change={"page":page,"text":"\nSecond version","expected_revision":info["revision"],"expected_hash":info["hash"]}
                result(tool("core_appendPage",change,token));print("PASS update with revision",flush=True)
                assert "Second version" in result(tool("core_getPage",{"page":page},token))
                rejected(tool("core_appendPage",change,token),"stale revision rejected")
                # Exact normalized read-back, including JSON-looking syntax and no-op.
                raw='{"fixture":true}'
                def save_fixture(text):
                    current=result(tool("core_getPageInfo",{"page":page},token))
                    return tool("core_savePage",{"page":page,"text":text,"expected_revision":current["revision"],"expected_hash":current["hash"]},token)
                result(save_fixture(raw))
                assert tool("core_getPage",{"page":page},token)["result"]["content"][0]["text"]==raw
                result(save_fixture(raw))
                current=result(tool("core_getPageInfo",{"page":page},token))
                result(tool("core_appendPage",{"page":page,"text":"\r\nNormalized tail\r","expected_revision":current["revision"],"expected_hash":current["hash"]},token))
                assert tool("core_getPage",{"page":page},token)["result"]["content"][0]["text"]==raw+"\nNormalized tail\n"
                # Fault injection in the isolated fixture: native save returns
                # success, but the persisted content changes before confirmation.
                native_saved=[]
                def corrupt_readback(called):
                    if called=="core_savePage":
                        native_saved.append(True)
                    elif called=="core_getPageInfo" and native_saved==[True]:
                        (wiki/"data/pages/playground/mcpoauth_fixture.txt").write_text("Different persisted fixture")
                        native_saved.append(False)
                Proxy.native_read_hook=corrupt_readback
                try:
                    denied=save_fixture("Expected fixture")
                    rejected(denied,"write readback mismatch rejected")
                    assert "write_confirmation_failed" in denied["result"]["content"][0]["text"]
                    assert native_saved==[True,False]
                finally:
                    Proxy.native_read_hook=None
                result(save_fixture("====== Test ======\nFirst version\nSecond version"))
                print("PASS exact normalized page confirmation, no-op, JSON syntax and readback mismatch",flush=True)
                linkinfo=result(tool("core_getPageInfo",{"page":page},token))
                linkargs={"page":page,"media_ids":["mediaopen:sample.txt","mediaopen:large.txt"],"expected_revision":linkinfo["revision"],"expected_hash":linkinfo["hash"]}
                rejected(tool("core_appendMediaLinks",linkargs,mt),"link append requires page scope")
                rejected(tool("core_appendMediaLinks",{**linkargs,"media_ids":["mediaopen:sample.txt","secret:hidden.txt"]},token),"link append denies inaccessible media")
                assert result(tool("core_getPageInfo",{"page":page},token))["hash"]==linkinfo["hash"]
                result(tool("core_appendMediaLinks",linkargs,token))
                linked=result(tool("core_getPage",{"page":page},token))
                assert "{{:mediaopen:sample.txt?linkonly|sample.txt}}" in linked and "{{:mediaopen:large.txt?linkonly|large.txt}}" in linked
                rejected(tool("core_appendMediaLinks",linkargs,token),"link append rejects stale revision")
                print("PASS attachment links with dual scope, ACL and page revision",flush=True)
                rejected(tool("core_savePage",{**args,"text":"\n "},token),"blank write rejected")
                rejected(tool("core_savePage",{**args,"page":"start"},token),"unlisted page denied")
                rejected(tool("plugin_acl_addAcl",{},token),"admin tool blocked")
                assert result(tool("core_getPageHistory",{"page":page},token))
                assert "error" in js(rpc(MCP,"core.savePage",args,token))
                print("PASS direct RPC bypass denied",flush=True)
                records=monitoring_rows()
                assert any(r["method"]=="native_guard" and r["outcome"]=="ok" for r in records)
                assert any(r["media_out"]>0 for r in records)
                assert any(r["media_in"]>0 for r in records)
                assert any(r["outcome"] in ("tool_error","rpc_error") for r in records)
                print("PASS real media transfer counters and native exclusive guard telemetry",flush=True)
                refreshed=js(status(req(meta["token_endpoint"],{"grant_type":"refresh_token","client_id":CLIENT,
                    "client_secret":SECRET,"refresh_token":tokens["refresh_token"],"resource":MCP}),200,"OAuth refresh"))
                status(rpc(MCP,"tools/list",token=token),401,"old access token revoked")
                assert result(tool("core_whoAmI",token=refreshed["access_token"]))["login"]==USER

                # Test an actual administrator opt-in and a fresh media token.
                # Original exact-host configuration was exercised above.
                if attachment is not None:
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                    au=BASE+"/doku.php?id=start&do=admin&page=mcpoauth"
                    ap=status(req(au),200,"public HTTPS administrator form")
                    assert b'name="media_file_mode"' in ap[2] and b'value="exact" selected' in ap[2]
                    csrf=re.search(rb'name="sectok" value="([^"]+)"',ap[2]).group(1).decode()
                    setting=state/"monitor-retention.txt"
                    oldcfg_bytes=conf.read_bytes()
                    form={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"monitor_retention","monitor_retention":"3"}
                    status(req(au,{**form,"sectok":"bad"}),200,"monitor retention CSRF denied")
                    assert not setting.exists()
                    monitor_admin=status(req(au,{**form,"sectok":csrf}),200,"admin retention configuration")
                    assert setting.read_text()=="3\n" and setting.stat().st_mode&0o777==0o600
                    assert conf.read_bytes()==oldcfg_bytes
                    assert result(tool("core_whoAmI",token=refreshed["access_token"]))["login"]==USER
                    assert b'name="monitor_retention"' in monitor_admin[2]
                    csrf=re.search(rb'name="sectok" value="([^"]+)"',monitor_admin[2]).group(1).decode()
                    print("PASS admin-only retention change with CSRF and existing OAuth token preserved",flush=True)
                    save={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"save",
                          "callback":CALLBACK,"enable_writes":"yes","write_pages":"playground:mcpoauth_fixture\nnodered",
                          "media_write_ids":lid,"media_file_hosts":"","media_file_mode":"public",
                          "change_confirm":"yes","sectok":csrf}
                    status(req(au,{**save,"media_write_ids":""}),200,"public HTTPS requires writable destination")
                    oldcfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                    assert not oldcfg.get("media_file_public_https",False)
                    status(req(au,save),200,"administrator enables public HTTPS")
                    newcfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                    assert newcfg["media_file_public_https"] is True and newcfg["media_file_hosts"]==[]
                    assert newcfg["media_write_epoch"]!=oldcfg["media_write_epoch"]
                    status(rpc(MCP,"tools/list",token=mt),401,"origin mode change revokes old media token")
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                    ov=secrets.token_urlsafe(64)
                    oq={**q,"scope":"wiki:read wiki:media:read wiki:media:write","state":secrets.token_hex(24),
                        "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(ov.encode()).digest()).decode().rstrip("=")}
                    oc=status(req(url(oq)),200,"public HTTPS OAuth consent")
                    ocsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',oc[2]).group(1).decode()
                    og=status(req(url(oq),{"csrf":ocsrf,"approve":"yes"}),302,"public HTTPS OAuth grant")
                    code=urllib.parse.parse_qs(urllib.parse.urlparse(og[1]["Location"]).query)["code"][0]
                    ot=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":CLIENT,
                        "client_secret":SECRET,"redirect_uri":CALLBACK,"code":code,"code_verifier":ov,"resource":MCP}),200,"public HTTPS token"))["access_token"]
                    onames={t["name"] for t in js(status(rpc(MCP,"tools/list",token=ot),200,"public HTTPS tool discovery"))["result"]["tools"]}
                    assert "core_uploadMediaFile" in onames and "core_replaceMediaFile" in onames
                    assert result(tool("core_probeMediaFile",{"file":{"file_id":"fixture","download_url":"https://unconfigured.example.com/signed"}},ot))=={"host":"unconfigured.example.com","configured":True,"fetched":False}
                    current=result(tool("core_getMediaDigest",{"media":lid},ot))
                    pre={"expected_revision":current["revision"],"expected_sha256":current["sha256"]}
                    rejected(tool("core_replaceMediaFile",{**from_file("/large.png","private.example.com"),**pre},ot),"public HTTPS private address denied")
                    rejected(tool("core_replaceMediaFile",{**from_file("/redirect"),**pre},ot),"public HTTPS redirect denied")
                    rejected(tool("core_replaceMediaFile",{**from_file("/oversize"),**pre},ot),"public HTTPS oversize denied")
                    assert lf.read_bytes()==attachment.first
                    time.sleep(1.1)
                    changed=result(tool("core_replaceMediaFile",{**from_file("/replacement.png"),**pre},ot))
                    assert changed["ok"] and changed["sha256"]==hashlib.sha256(attachment.second).hexdigest() and lf.read_bytes()==attachment.second
                    print("PASS actual public HTTPS opt-in, token revocation, unlisted TLS import and private/redirect/size denials",flush=True)

                    # Explicit ACL-only mode, no exact IDs at all.
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                    aa=status(req(au),200,"ACL-only mode administrator form")
                    assert b'name="media_write_acl_all"' in aa[2]
                    ascsrf=re.search(rb'name="sectok" value="([^"]+)"',aa[2]).group(1).decode()
                    bad_stream={**save,"media_write_ids":"","media_write_acl_all":"yes","media_stream_mib":"513","media_stream_timeout":"120","sectok":ascsrf}
                    invalid_stream=status(req(au,bad_stream),200,"invalid stream settings rejected")
                    assert b"Invalid disk streaming settings" in invalid_stream[2] or "Neplatné nastavení diskového přenosu".encode() in invalid_stream[2]
                    assert result(tool("core_getAccessStatus",token=ot))["stream_upload_max_bytes"]==0
                    acl_save={**save,"media_write_ids":"","media_write_acl_all":"yes","media_stream_mib":"128","media_stream_timeout":"60","sectok":ascsrf}
                    status(req(au,acl_save),200,"administrator enables ACL-only attachment writes")
                    acfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                    assert acfg["media_write_acl_all"] is True and acfg["media_write_ids"]==[]
                    assert acfg["media_stream_mib"]==128 and acfg["media_stream_timeout"]==60
                    assert acfg["media_write_epoch"]!=newcfg["media_write_epoch"]
                    status(rpc(MCP,"tools/list",token=ot),401,"ACL-only policy revokes old access token")
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                    rate_marker=tmp/"nginx-rate-policy"
                    if fpm_backend:
                        os.killpg(proc.pid,signal.SIGTERM);proc.wait(timeout=10)
                        rate_marker.touch(mode=0o600)
                        proc=start_backend(wiki,20,logf)
                        for _ in range(40):
                            try:
                                if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                            except (OSError,urllib.error.URLError):pass
                            time.sleep(.25)
                        else:raise RuntimeError("Rate-limited FPM fixture startup failed")
                    av=secrets.token_urlsafe(64)
                    aq={**oq,"state":secrets.token_hex(24),
                        "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(av.encode()).digest()).decode().rstrip("=")}
                    ac=status(req(url(aq)),200,"ACL-only OAuth consent")
                    assert b"no ID list" in ac[2] or b"bez seznamu ID" in ac[2]
                    acsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',ac[2]).group(1).decode()
                    ag=status(req(url(aq),{"csrf":acsrf,"approve":"yes"}),302,"ACL-only OAuth grant")
                    acode=urllib.parse.parse_qs(urllib.parse.urlparse(ag[1]["Location"]).query)["code"][0]
                    issued=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":CLIENT,
                        "client_secret":SECRET,"redirect_uri":CALLBACK,"code":acode,"code_verifier":av,"resource":MCP}),200,"ACL-only token"))
                    at=issued["access_token"]
                    if fpm_backend:
                        refreshed=js(status(req(meta["token_endpoint"],{"grant_type":"refresh_token","client_id":CLIENT,
                            "client_secret":SECRET,"refresh_token":issued["refresh_token"],"resource":MCP}),200,"refresh through rate-limited Nginx"))
                        at=refreshed["access_token"]
                        target="mediawrite:rate-fixture.png"
                        transferred=result(tool("core_uploadMediaFile",{"media":target,"file":batch_file("/large.png")},at))
                        expected_digest=hashlib.sha256(attachment.first).hexdigest()
                        assert transferred["sha256"]==expected_digest
                        assert (wiki/"data/media/mediawrite/rate-fixture.png").read_bytes()==attachment.first
                        assert result(tool("core_getMediaDigest",{"media":target},at))["sha256"]==expected_digest
                        def anonymous_burst(_):
                            connection=http.client.HTTPSConnection("localhost",18443,context=ctx,timeout=30)
                            try:
                                connection.request("POST","/lib/plugins/mcpoauth/mcp.php",body=b'{}',
                                    headers={"Content-Type":"application/json"})
                                response=connection.getresponse()
                                return response.status,response.getheader("Retry-After"),response.read()
                            finally:connection.close()
                        with ThreadPoolExecutor(max_workers=8) as pool:
                            responses=list(pool.map(anonymous_burst,range(40)))
                        assert {401,429}=={r[0] for r in responses},responses
                        assert all(r[1]=="1" and json.loads(r[2])=={"error":"temporarily_unavailable"}
                            for r in responses if r[0]==429)
                        time.sleep(2.1)
                        assert result(tool("core_getMediaDigest",{"media":target},at))["sha256"]==expected_digest
                        print("PASS real consent, refresh, attachment integrity and 429 recovery with documented Nginx rate policy",flush=True)
                        os.killpg(proc.pid,signal.SIGTERM);proc.wait(timeout=10)
                        rate_marker.unlink()
                        proc=start_backend(wiki,20,logf)
                        for _ in range(40):
                            try:
                                if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                            except (OSError,urllib.error.URLError):pass
                            time.sleep(.25)
                        else:raise RuntimeError("Unthrottled FPM fixture restart failed")
                    ast=result(tool("core_getAccessStatus",token=at))
                    assert ast["media_write_acl_all"] and ast["media_write_authorized"] and ast["file_upload_authorized"]
                    assert ast["stream_upload_max_bytes"]==128*1048576 and ast["stream_timeout_seconds"]==60
                    assert {"stl","3mf"}<=set(ast["stream_upload_formats"]) and "json" not in ast["stream_upload_formats"]
                    anames={t["name"] for t in js(status(rpc(MCP,"tools/list",token=at),200,"ACL-only discovery"))["result"]["tools"]}
                    assert {"core_uploadMedia","core_uploadMediaFile","core_uploadMediaFiles","core_pickerUploadMediaFile","core_replaceMedia","core_deleteMedia","core_restoreMedia"}<=anames
                    # Native MIME configuration is independent of the catalog.
                    assert "rsc" in ast["media_format_catalog"]
                    native_mime=wiki/"conf/mime.local.conf"
                    saved_mime=native_mime.read_bytes() if native_mime.exists() else None
                    rejected(tool("core_uploadMedia",upload_args("mediawrite:missing-mime.rsc",b"/system identity print\n"),at),"unconfigured technical MIME denied")
                    native_mime.write_bytes((saved_mime or b"")+b"\n"+(ROOT/"docs/mime.technical.conf").read_bytes())
                    try:
                        import gzip,io,zipfile
                        package=io.BytesIO()
                        with zipfile.ZipFile(package,"w") as z:
                            z.writestr("[Content_Types].xml",'<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
                            z.writestr("word/document.xml","<document/>")
                        tests={"router.rsc":b"/system identity print\n","compose.yaml":b"services: {}\n",
                               "settings.xml":b"<root/>","archive.tar.gz":gzip.compress(b"synthetic archive fixture"),
                               "model.step":b"ISO-10303-21;\nEND-ISO-10303-21;",
                               "report.docx":package.getvalue()}
                        fmt=result(tool("core_getAccessStatus",token=at))
                        assert {"rsc","yaml","xml","gz","step","docx"}<=set(fmt["media_formats_native_ready"])
                        for name,data in tests.items():
                            target="mediawrite:"+name
                            written=result(tool("core_uploadMedia",upload_args(target,data),at))
                            digest=result(tool("core_getMediaDigest",{"media":target},at))
                            assert written["sha256"]==digest["sha256"]==hashlib.sha256(data).hexdigest()
                            assert (wiki/"data/media/mediawrite"/name).read_bytes()==data
                            print("PASS actual native technical format",name,flush=True)
                        rejected(tool("core_uploadMedia",upload_args("mediawrite:bad.xml",b"<!DOCTYPE x><x/>"),at),"native XML DTD denied")
                        rejected(tool("core_uploadMedia",upload_args("mediawrite:bad.docx",b"not office"),at),"native false Office denied")
                        rejected(tool("core_uploadMedia",upload_args("secret:router.rsc",b"/system identity print\n"),at),"technical ACL remains enforced")
                        # Real TLS import of a binary STL near the configured
                        # 128 MiB boundary; the HTTPS fixture streams zero triangles.
                        import struct
                        sid="mediawrite:stream-model.stl";sf=wiki/"data/media/mediawrite/stream-model.stl"
                        def stream_args(path,media=sid):
                            return {"media":media,"file":batch_file(path)}
                        def stl_expected(mib):
                            count=(mib*1048576-84)//50
                            h=hashlib.sha256(bytes(80)+struct.pack("<I",count))
                            left=50*count;chunk=bytes(1048576)
                            while left:
                                n=min(left,len(chunk));h.update(chunk[:n]);left-=n
                            return 84+50*count,h.hexdigest()
                        lane=state/"media-stream.lock"
                        lane.touch(mode=0o600)
                        with lane.open("r+b") as held:
                            fcntl.flock(held,fcntl.LOCK_EX|fcntl.LOCK_NB)
                            rejected(tool("core_uploadMediaFile",stream_args("/stream-small.stl"),at),"stream lane contention denied")
                        rejected(tool("core_uploadMediaFile",stream_args("/redirect"),at),"stream HTTPS redirect denied")
                        rejected(tool("core_uploadMediaFile",stream_args("/stream-invalid.stl"),at),"large invalid STL triangle count denied")
                        rejected(tool("core_uploadMediaFile",stream_args("/stream-overflow.stl"),at),"stream byte limit enforced")
                        rejected(tool("core_uploadMediaFile",stream_args("/stream-small.stl","secret:stream-denied.stl"),at),"stream native ACL denied")
                        assert not sf.exists() and not (wiki/"data/media/secret/stream-denied.stl").exists()
                        assert not list(state.glob("media-incoming-*")) and not list(state.glob("media-stream-stage-*"))
                        expected_size,expected_sha=stl_expected(128)
                        streamed=result(tool("core_uploadMediaFile",stream_args("/stream.stl"),at))
                        assert streamed["size"]==expected_size and streamed["sha256"]==expected_sha
                        assert sf.stat().st_size==expected_size
                        with sf.open("rb") as fp: assert hashlib.file_digest(fp,"sha256").hexdigest()==expected_sha
                        assert result(tool("core_getMediaDigest",{"media":sid},at))["sha256"]==expected_sha
                        rejected(tool("core_getMedia",{"media":sid},at),"large stream inline cap preserved")
                        rejected(tool("core_pickerExportMedia",{"media":sid},at),"large stream export cap preserved")
                        rejected(tool("core_uploadMediaFile",stream_args("/stream-small.stl"),at),"stream no-clobber")
                        time.sleep(1.1)
                        smaller=result(tool("core_replaceMediaFile",{**stream_args("/stream-small.stl"),**expect(streamed)},at))
                        assert (smaller["size"],smaller["sha256"])==stl_expected(16)
                        assert result(tool("core_getMediaDigest",{"media":sid,"rev":streamed["revision"]},at))["sha256"]==expected_sha
                        rejected(tool("core_replaceMediaFile",{**stream_args("/stream-small.stl"),**expect(streamed)},at),"stream stale revision denied")
                        time.sleep(1.1)
                        restored_stream=result(tool("core_restoreMedia",{"media":sid,"source_revision":streamed["revision"],"source_sha256":expected_sha,**expect(smaller)},at))
                        assert restored_stream["size"]==expected_size and restored_stream["sha256"]==expected_sha
                        time.sleep(1.1)
                        assert result(tool("core_deleteMedia",{"media":sid,**expect(restored_stream)},at))["deleted"]
                        assert not sf.exists()
                        assert result(tool("core_getMediaDigest",{"media":sid,"rev":restored_stream["revision"]},at))["sha256"]==expected_sha
                        assert not list(state.glob("media-incoming-*")) and not list(state.glob("media-stream-stage-*")) and not list(state.glob("media-intent-*.json"))
                        print("PASS real TLS 128 MiB binary STL stream, digest, replace, historical restore, delete, limits and cleanup",flush=True)
                        # Exercise the actual proxy and native file-backed 3MF validator.
                        tid="mediawrite:stream-model.3mf";tf=wiki/"data/media/mediawrite/stream-model.3mf"
                        fixtures=Path(os.environ["MCP_3MF_FIXTURES"])
                        original3=fixtures/"large.3mf"
                        with original3.open("rb") as fp: sha3=hashlib.file_digest(fp,"sha256").hexdigest()
                        for invalid in ("dtd","ratio","crc"):
                            rejected(tool("core_uploadMediaFile",stream_args("/"+invalid+".3mf",tid),at),"3MF invalid package "+invalid)
                            assert not tf.exists()
                        rejected(tool("core_uploadMediaFile",stream_args("/small.3mf","secret:stream-denied.3mf"),at),"3MF native ACL denied")
                        # Observe the private receipt at the real native RPC boundary.
                        # The proxy must have completed expensive validation before
                        # acquiring the wiki-wide exclusive guard.
                        observed=[]
                        def inspect_receipt(nonce):
                            intent=json.loads((state/("media-intent-"+nonce+".json")).read_text())
                            rec=intent["validated"]
                            assert rec=={"format":"3mf","mime":"application/octet-stream","download":True,
                                         "size":original3.stat().st_size,"sha256":sha3}
                            assert intent["stage"]=={"size":rec["size"],"sha256":rec["sha256"]}
                            with guard.open("r+b") as held:
                                fcntl.flock(held,fcntl.LOCK_SH|fcntl.LOCK_NB)
                                fcntl.flock(held,fcntl.LOCK_UN)
                            observed.append(nonce)
                        # Corrupt only disposable test receipt metadata to prove native rejection.
                        def bad_receipt(nonce):
                            path=state/("media-intent-"+nonce+".json")
                            obj=json.loads(path.read_text())
                            obj["validated"]["sha256"]="0"*64
                            path.write_text(json.dumps(obj))
                        Proxy.native_intent_hook=bad_receipt
                        try:
                            rejected(tool("core_uploadMediaFile",stream_args("/small.3mf",tid),at),"tampered validation receipt rejected")
                            assert not tf.exists()
                        finally: Proxy.native_intent_hook=None
                        Proxy.native_intent_hook=inspect_receipt
                        try: model3=result(tool("core_uploadMediaFile",stream_args("/large.3mf",tid),at))
                        finally: Proxy.native_intent_hook=None
                        assert len(observed)==1
                        print("PASS 3MF validation receipt before native lock, exact hash and MIME binding",flush=True)
                        assert model3["size"]==original3.stat().st_size and model3["sha256"]==sha3
                        with tf.open("rb") as fp: assert hashlib.file_digest(fp,"sha256").hexdigest()==sha3
                        assert result(tool("core_getMediaDigest",{"media":tid},at))["sha256"]==sha3
                        rejected(tool("core_uploadMediaFile",stream_args("/small.3mf",tid),at),"3MF no-clobber")
                        time.sleep(1.1)
                        small3=result(tool("core_replaceMediaFile",{**stream_args("/small.3mf",tid),**expect(model3)},at))
                        assert small3["size"]==(fixtures/"small.3mf").stat().st_size
                        assert result(tool("core_getMediaDigest",{"media":tid,"rev":model3["revision"]},at))["sha256"]==sha3
                        time.sleep(1.1)
                        restored3=result(tool("core_restoreMedia",{"media":tid,"source_revision":model3["revision"],"source_sha256":sha3,**expect(small3)},at))
                        assert restored3["sha256"]==sha3
                        time.sleep(1.1)
                        assert result(tool("core_deleteMedia",{"media":tid,**expect(restored3)},at))["deleted"]
                        assert not tf.exists() and not list(state.glob("media-incoming-*")) and not list(state.glob("media-stream-stage-*"))
                        print("PASS actual TLS 3MF upload with 220 MiB XML, unchanged SHA-256, replace, historical restore, ACL and cleanup",flush=True)

                    finally:
                        if saved_mime is None: native_mime.unlink()
                        else: native_mime.write_bytes(saved_mime)
                    aid="mediawrite:acl-only-regression.png"
                    anew=result(tool("core_uploadMedia",upload_args(aid,first),at))
                    assert anew["sha256"]==hashlib.sha256(first).hexdigest()
                    rejected(tool("core_uploadMedia",upload_args(aid,second),at),"ACL-only mode still forbids overwrite")
                    rejected(tool("core_uploadMedia",upload_args("secret:acl-only-denied.png",first),at),"ACL-only mode still respects forbidden namespace")
                    assert not (wiki/"data/media/secret/acl-only-denied.png").exists()
                    time.sleep(1.1)
                    achanged=result(tool("core_replaceMedia",{**upload_args(aid,second),**expect(anew)},at))
                    assert achanged["sha256"]==hashlib.sha256(second).hexdigest()
                    time.sleep(1.1)
                    arestored=result(tool("core_restoreMedia",{"media":aid,"source_revision":anew["revision"],"source_sha256":anew["sha256"],**expect(achanged)},at))
                    assert arestored["sha256"]==anew["sha256"]
                    # Native media history uses whole-second revisions. Do not delete
                    # a revision in its creation second: archive() deliberately refuses it.
                    time.sleep(1.1)
                    assert result(tool("core_deleteMedia",{"media":aid,**expect(arestored)},at))["deleted"]
                    assert not (wiki/"data/media/mediawrite/acl-only-regression.png").exists()
                    archived=result(tool("core_getMediaDigest",{"media":aid,"rev":arestored["revision"]},at))
                    assert archived["sha256"]==arestored["sha256"]
                    print("PASS ACL-only deletion preserves archived revision",flush=True)
                    limited_id="mediaupload:acl-only-limited.png"
                    alim=result(tool("core_uploadMedia",upload_args(limited_id,first),at))
                    rejected(tool("core_deleteMedia",{"media":limited_id,**expect(alim)},at),"ACL-only mode upload permission does not imply delete")
                    picker_id="mediawrite:acl-only-picker.png"
                    apick=result(tool("core_pickerUploadMediaFile",{"media":picker_id,"file":batch_file("/large.png")},at))
                    assert apick["sha256"]==hashlib.sha256(attachment.first).hexdigest()
                    abids=["mediawrite:acl-only-batch-a.png","mediawrite:acl-only-batch-b.png"]
                    abatch=result(tool("core_uploadMediaFiles",{"media_ids":abids,"files":[batch_file("/large.png"),batch_file("/replacement.png")]},at))
                    assert abatch["complete"] and [x["status"] for x in abatch["items"]]==["confirmed","confirmed"]
                    rejected(tool("core_uploadMediaFiles",{"media_ids":["secret:acl-only-batch.png"],"files":[batch_file("/large.png")]},at),"ACL-only batch respects forbidden namespace")
                    assert not (wiki/"data/media/secret/acl-only-batch.png").exists()
                    print("PASS actual ACL-only admin opt-in, new OAuth grant, upload, replace, restore, delete, batch and picker without exact IDs",flush=True)

                    # Turning it off with an empty list disables writes/import again.
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                    da=status(req(au),200,"ACL-only disable form")
                    dcsrf=re.search(rb'name="sectok" value="([^"]+)"',da[2]).group(1).decode()
                    # Pause a disposable native intent before execution. Changing
                    # the media policy must invalidate it, even after OAuth admission.
                    reached=threading.Event();resume=threading.Event()
                    def pause_intent(_):
                        reached.set()
                        if not resume.wait(20):raise RuntimeError("fixture intent barrier timed out")
                    concurrent_id="mediawrite:revocation-pending.png"
                    Proxy.native_intent_hook=pause_intent
                    try:
                        with ThreadPoolExecutor(max_workers=1) as pool:
                            pending=pool.submit(tool,"core_uploadMedia",upload_args(concurrent_id,first),at)
                            try:
                                assert reached.wait(15),"native intent did not reach barrier"
                                status(req(au,{**save,"media_write_ids":"","media_file_mode":"exact","media_stream_mib":"0","sectok":dcsrf}),200,"administrator disables ACL-only mode")
                            finally:resume.set()
                            rejected(pending.result(timeout=40),"changed media policy denies pending native mutation")
                    finally:
                        resume.set();Proxy.native_intent_hook=None
                    assert not (wiki/"data/media/mediawrite/revocation-pending.png").exists()
                    assert not list(state.glob("media-intent-*.json"))
                    dcfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                    assert dcfg["media_write_acl_all"] is False and dcfg["media_write_ids"]==[] and not dcfg["media_file_public_https"]
                    status(rpc(MCP,"tools/list",token=at),401,"disabling ACL-only mode revokes old token")
                    assert "wiki:media:write" not in js(status(req(ISSUER+"/oauth.php?action=metadata"),200,"disabled media scope metadata"))["scopes_supported"]
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                    print("PASS empty disabled policy after ACL-only opt-out",flush=True)

                # Explicit page deletion: real native savePage with separate admin policy
                # and OAuth scope. Only synthetic fixture pages are ever removed.
                assert "wiki:delete" not in js(status(req(ISSUER+"/oauth.php?action=metadata"),200,"deletion disabled by default"))["scopes_supported"]
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                du=BASE+"/doku.php?id=start&do=admin&page=mcpoauth"
                dp=status(req(du),200,"page deletion policy form")
                assert b'name="delete_pages"' in dp[2]
                dcsrf=re.search(rb'name="sectok" value="([^"]+)"',dp[2]).group(1).decode()
                target="playground:delete_fixture"
                refpage="playground:delete_reference"
                dsave={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"save",
                       "callback":CALLBACK,"enable_writes":"yes",
                       "write_pages":"playground:mcpoauth_fixture\nnodered\n"+target+"\n"+refpage+"\nsecret:private",
                       "delete_pages":target+"\nsecret:private","media_write_ids":"","media_file_hosts":"",
                       "media_file_mode":"exact","media_stream_mib":"0","change_confirm":"yes","sectok":dcsrf}
                status(req(du,{**dsave,"delete_pages":"*"}),200,"wildcard deletion without wildcard write rejected")
                cfg_before=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                assert not cfg_before.get("delete_pages",[])
                status(req(du,{**dsave,"delete_pages":"start"}),200,"deletion outside write allowlist rejected")
                cfg_before=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                assert not cfg_before.get("delete_pages",[])
                status(req(du,dsave),200,"administrator enables exact page deletion targets")
                cfg_after=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                assert cfg_after["delete_pages"]==[target,"secret:private"]
                assert len(cfg_after["page_delete_epoch"])==64
                assert "wiki:delete" in js(status(req(ISSUER+"/oauth.php?action=metadata"),200,"deletion scope configured"))["scopes_supported"]
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                def page_delete_token(scope,include_refresh=False):
                    v=secrets.token_urlsafe(64)
                    dq={**q,"scope":scope,"state":secrets.token_hex(24),
                        "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(v.encode()).digest()).decode().rstrip("=")}
                    consent=status(req(url(dq)),200,"page policy OAuth consent")
                    if "wiki:delete" in scope:
                        assert b"wiki:delete" in consent[2]
                    csrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',consent[2]).group(1).decode()
                    grant=status(req(url(dq),{"csrf":csrf,"approve":"yes"}),302,"page policy OAuth grant")
                    code=urllib.parse.parse_qs(urllib.parse.urlparse(grant[1]["Location"]).query)["code"][0]
                    issued=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":CLIENT,
                        "client_secret":SECRET,"redirect_uri":CALLBACK,"code":code,"code_verifier":v,"resource":MCP}),200,"page policy token"))
                    return issued if include_refresh else issued["access_token"]
                wt=page_delete_token("wiki:read wiki:write")
                ds=result(tool("core_getAccessStatus",token=wt))
                assert ds["page_delete_configured"] and not ds["page_delete_authorized"] and not ds["page_delete_acl_all"]
                result(tool("core_savePage",{"page":target,"text":"====== Deletion fixture ======\nOriginal content","expected_revision":0,"expected_hash":""},wt))
                di=result(tool("core_getPageInfo",{"page":target},wt))
                pre={"page":target,"expected_revision":di["revision"],"expected_hash":di["hash"],"confirm":True}
                denied=tool("core_deletePage",pre,wt)
                assert denied["result"]["isError"] and "wiki:delete" in denied["result"]["_meta"]["mcp/www_authenticate"][0]
                dt=page_delete_token("wiki:read wiki:write wiki:delete")
                ds=result(tool("core_getAccessStatus",token=dt))
                assert ds["page_delete_authorized"]
                descriptors=js(status(rpc(MCP,"tools/list",token=dt),200,"delete descriptor"))["result"]["tools"]
                dd=next(d for d in descriptors if d["name"]=="core_deletePage")
                assert dd["annotations"]["destructiveHint"] and not dd["annotations"]["readOnlyHint"]
                assert dd["securitySchemes"]==[{"type":"oauth2","scopes":["wiki:read","wiki:write","wiki:delete"]}]
                rejected(tool("core_savePage",{k:v for k,v in pre.items() if k!="confirm"}|{"text":""},dt),"blank ordinary save still denied with delete scope")
                rejected(tool("core_deletePage",{**pre,"confirm":False},dt),"deletion needs explicit confirmation")
                rejected(tool("core_deletePage",{**pre,"expected_hash":"0"*32},dt),"stale delete hash denied")
                rejected(tool("core_deletePage",{**pre,"expected_revision":di["revision"]-1},dt),"stale delete revision denied")
                ni=result(tool("core_getPageInfo",{"page":"nodered"},dt))
                rejected(tool("core_deletePage",{**pre,"page":"nodered","expected_revision":ni["revision"],"expected_hash":ni["hash"]},dt),"ordinary write allowlist cannot grant deletion")
                rejected(tool("core_deletePage",{**pre,"page":"secret:private"},dt),"native ACL denies deletion")
                result(tool("core_savePage",{"page":refpage,"text":"[["+":"+target+"]]","expected_revision":0,"expected_hash":""},dt))
                time.sleep(1.1)
                # Reindex explicitly to exercise native indexed backlink checking.
                command("php",str(wiki/"bin/indexer.php"),"-c")
                assert refpage in result(tool("core_getPageBackLinks",{"page":target},native,url=UPSTREAM))
                denied=tool("core_deletePage",pre,dt)
                assert denied["result"]["isError"] and "delete_page_referenced" in denied["result"]["content"][0]["text"]
                ri=result(tool("core_getPageInfo",{"page":refpage},dt))
                time.sleep(1.1)
                result(tool("core_savePage",{"page":refpage,"text":"Reference removed","expected_revision":ri["revision"],"expected_hash":ri["hash"]},dt))
                command("php",str(wiki/"bin/indexer.php"),"-c")
                assert not result(tool("core_getPageBackLinks",{"page":target},native,url=UPSTREAM))
                result(tool("core_deletePage",pre,dt))
                rejected(tool("core_getPageInfo",{"page":target},dt),"deleted page absent")
                old=result(tool("core_getPageInfo",{"page":target,"rev":di["revision"]},dt))
                assert old["hash"]==di["hash"]
                assert "Original content" in result(tool("core_getPage",{"page":target,"rev":di["revision"]},dt))
                assert not (wiki/"data/pages/playground/delete_fixture.txt").exists()
                assert result(tool("core_getPageInfo",{"page":"nodered"},dt))["hash"]==ni["hash"]
                rejected(tool("core_deletePage",pre,dt),"repeat deletion rejected")
                print("PASS native page deletion, independent OAuth, exact allowlist, ACL, stale revision, backlink and retained history",flush=True)
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                dp=status(req(du),200,"page deletion wildcard form")
                dcsrf=re.search(rb'name="sectok" value="([^"]+)"',dp[2]).group(1).decode()
                wildsave={**dsave,"write_pages":"*","delete_pages":"*","sectok":dcsrf}
                for invalid in [{"delete_pages":"*\n"+target},{"delete_pages":target+"\n*"},{"delete_pages":"playground:*"},{"enable_writes":""}]:
                    status(req(du,{**wildsave,**invalid}),200,"invalid wildcard deletion policy rejected")
                    unchanged=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                    assert unchanged["delete_pages"]==cfg_after["delete_pages"]
                    assert unchanged["page_delete_epoch"]==cfg_after["page_delete_epoch"]
                status(req(du,wildsave),200,"administrator enables wiki-wide deletion")
                cfg_wild=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                assert cfg_wild["delete_pages"]==["*"] and cfg_wild["write_pages"]==["*"]
                assert cfg_wild["page_delete_epoch"]!=cfg_after["page_delete_epoch"]
                status(rpc(MCP,"tools/list",token=dt),401,"wildcard opt-in revokes old deletion token")
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                wwt=page_delete_token("wiki:read wiki:write")
                wstatus=result(tool("core_getAccessStatus",token=wwt))
                assert wstatus["page_delete_acl_all"] and wstatus["page_delete_configured"] and not wstatus["page_delete_authorized"]
                wi=result(tool("core_getPageInfo",{"page":refpage},wwt))
                wp={"page":refpage,"expected_revision":wi["revision"],"expected_hash":wi["hash"],"confirm":True}
                denied=tool("core_deletePage",wp,wwt)
                assert denied["result"]["isError"] and "wiki:delete" in denied["result"]["_meta"]["mcp/www_authenticate"][0]
                wdt=page_delete_token("wiki:read wiki:write wiki:delete")
                wstatus=result(tool("core_getAccessStatus",token=wdt))
                assert wstatus["page_delete_acl_all"] and wstatus["page_delete_authorized"]
                rejected(tool("core_deletePage",{**wp,"page":"*"},wdt),"wildcard policy does not allow wildcard call target")
                rejected(tool("core_deletePage",{**wp,"confirm":False},wdt),"wiki-wide delete requires confirmation")
                rejected(tool("core_deletePage",{**wp,"expected_hash":"0"*32},wdt),"wiki-wide delete requires current MD5")
                rejected(tool("core_deletePage",{**wp,"expected_revision":wi["revision"]-1},wdt),"wiki-wide delete requires current revision")
                denied=tool("core_deletePage",{**wp,"page":"secret:private"},wdt)
                assert denied["result"]["isError"] and "write_acl_denied" in denied["result"]["content"][0]["text"]
                assert (wiki/"data/pages/secret/private.txt").exists()
                rejected(tool("core_savePage",{k:v for k,v in wp.items() if k!="confirm"}|{"text":""},wdt),"wiki-wide blank save remains denied")
                wref="playground:wikiwide_reference"
                result(tool("core_savePage",{"page":wref,"text":"[["+":"+refpage+"]]","expected_revision":0,"expected_hash":""},wdt))
                time.sleep(1.1)
                command("php",str(wiki/"bin/indexer.php"),"-c")
                assert wref in result(tool("core_getPageBackLinks",{"page":refpage},native,url=UPSTREAM))
                denied=tool("core_deletePage",wp,wdt)
                assert denied["result"]["isError"] and "delete_page_referenced" in denied["result"]["content"][0]["text"]
                wr=result(tool("core_getPageInfo",{"page":wref},wdt))
                result(tool("core_savePage",{"page":wref,"text":"Reference removed","expected_revision":wr["revision"],"expected_hash":wr["hash"]},wdt))
                command("php",str(wiki/"bin/indexer.php"),"-c")
                result(tool("core_deletePage",wp,wdt))
                rejected(tool("core_getPageInfo",{"page":refpage},wdt),"wiki-wide target absent")
                assert not (wiki/"data/pages/playground/delete_reference.txt").exists()
                old=result(tool("core_getPageInfo",{"page":refpage,"rev":wi["revision"]},wdt))
                assert old["hash"]==wi["hash"]
                print("PASS wiki-wide deletion, independent OAuth, native ACL, backlink, history and exact call target",flush=True)
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                dp=status(req(du),200,"page deletion disable form")
                dcsrf=re.search(rb'name="sectok" value="([^"]+)"',dp[2]).group(1).decode()
                status(req(du,{**dsave,"delete_pages":"","sectok":dcsrf}),200,"disable page deletion")
                status(rpc(MCP,"tools/list",token=wdt),401,"wiki-wide deletion opt-out revokes token")
                cfg_disabled=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(conf)))
                assert cfg_disabled["delete_pages"]==[] and cfg_disabled["page_delete_epoch"]!=cfg_wild["page_delete_epoch"]
                status(rpc(MCP,"tools/list",token=dt),401,"deletion policy change revokes old token")
                assert "wiki:delete" not in js(status(req(ISSUER+"/oauth.php?action=metadata"),200,"deletion scope removed"))["scopes_supported"]
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                print("PASS deletion opt-out and token revocation",flush=True)

                # Revocation is an admission boundary, not a cancellation API.
                # Pause after OAuth admission and before a native mutation.
                inflight=page_delete_token("wiki:read wiki:write",include_refresh=True)
                access=inflight["access_token"]
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                revform=status(req(du),200,"revocation form")
                revcsrf=re.search(rb'name="sectok" value="([^"]+)"',revform[2]).group(1).decode()
                reached=threading.Event();resume=threading.Event()
                def pause_save(called):
                    if called=="core_savePage":
                        reached.set()
                        if not resume.wait(20):raise RuntimeError("fixture save barrier timed out")
                Proxy.native_read_hook=pause_save
                try:
                    with ThreadPoolExecutor(max_workers=1) as pool:
                        pending=pool.submit(tool,"core_savePage",{"page":target,"text":"Admitted fixture",
                            "expected_revision":0,"expected_hash":""},access)
                        try:
                            assert reached.wait(15),"native save did not reach barrier"
                            status(req(du,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"revoke",
                                "change_confirm":"yes","sectok":revcsrf}),200,"administrator revokes during admitted write")
                            status(rpc(MCP,"tools/list",token=access),401,"new MCP request denied after revocation")
                            status(req(meta["token_endpoint"],{"grant_type":"refresh_token","client_id":CLIENT,
                                "client_secret":SECRET,"refresh_token":inflight["refresh_token"],"resource":MCP}),400,
                                "refresh denied after explicit revocation")
                        finally:resume.set()
                        result(pending.result(timeout=40))
                finally:
                    resume.set();Proxy.native_read_hook=None
                assert (wiki/"data/pages/playground/delete_fixture.txt").read_text()=="Admitted fixture"
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                fresh=page_delete_token("wiki:read wiki:write")
                current=result(tool("core_getPageInfo",{"page":target},fresh))
                reached=threading.Event();resume=threading.Event()
                acl_path=wiki/"conf/acl.auth.php";original_acl=acl_path.read_bytes()
                Proxy.native_read_hook=pause_save
                try:
                    with ThreadPoolExecutor(max_workers=1) as pool:
                        pending=pool.submit(tool,"core_savePage",{"page":target,"text":"Must not persist",
                            "expected_revision":current["revision"],"expected_hash":current["hash"]},fresh)
                        try:
                            assert reached.wait(15),"ACL fixture did not reach barrier"
                            acl_path.write_bytes(original_acl+b"\n"+target.encode()+b" @mcp 0\n")
                        finally:resume.set()
                        rejected(pending.result(timeout=40),"native ACL change denies pending write")
                finally:
                    resume.set();Proxy.native_read_hook=None;acl_path.write_bytes(original_acl)
                assert result(tool("core_getPage",{"page":target},fresh))=="Admitted fixture"
                print("PASS OAuth admission boundary, refresh denial and native ACL recheck",flush=True)

                # Admin wizard: exercise a clean install in the same disposable wiki.
                (wiki/"conf/mcpoauth.path").unlink()
                managed=tmp/"managed-state"
                admin_url=BASE+"/doku.php?id=start&do=admin&page=mcpoauth"
                def csrf_for(page):
                    m=re.search(rb'name="sectok" value="([^"]+)"',page[2])
                    assert m,"Admin form CSRF token absent"
                    return m.group(1).decode()
                payload={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"install","base_url":BASE,
                         "callback":CALLBACK,"mcp_user":USER,"private_dir":str(managed),"private_confirm":"yes"}
                req(admin_url,payload)
                assert not managed.exists(),"Non-admin provisioned credentials"
                print("PASS non-admin wizard blocked",flush=True)
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                login=req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                assert login[0] in (200,302,303)
                page=status(req(admin_url),200,"admin wizard reachable")
                assert b"Generate keys and configure OAuth" in page[2],"Setup form absent"
                csrf=csrf_for(page)
                req(admin_url,{**payload,"sectok":"bad"})
                assert not managed.exists(),"CSRF setup bypass"
                print("PASS wizard CSRF blocked",flush=True)
                req(admin_url,{**payload,"sectok":csrf,"private_dir":str(wiki/"public-keys")})
                assert not (wiki/"public-keys").exists(),"Created keys in web root"
                print("PASS wizard web-root storage rejected",flush=True)
                req(admin_url,{**payload,"sectok":csrf,"mcp_user":"fixture_admin"})
                assert not (managed/"private.pem").exists(),"Privileged MCP user accepted"
                print("PASS wizard privileged user rejected",flush=True)
                created=status(req(admin_url,{**payload,"sectok":csrf}),200,"wizard automatic setup")
                m=re.search(rb'id="mcpoauth-new-secret">([a-f0-9]{64})</code>',created[2])
                assert m,"Generated secret absent"
                client_secret=m.group(1).decode()
                assert "no-store" in created[1].get("Cache-Control",""),"Secret response cacheable"
                assert all((managed/n).stat().st_mode&0o077==0 for n in ("local.php","private.pem","public.pem"))
                assert client_secret not in (managed/"local.php").read_text(),"Plain secret persisted"
                assert (managed/"local.php").is_file() and (wiki/"conf/mcpoauth.path").read_text().strip()==str(managed/"local.php")
                follow=status(req(admin_url),200,"wizard configured")
                assert client_secret.encode() not in follow[2],"Secret shown again"
                saved=(managed/"local.php").read_bytes()
                if os.environ.get("MCP_BROWSER_TEST")=="1":
                    from playwright.sync_api import sync_playwright
                    with sync_playwright() as pw:
                        browser=pw.chromium.launch(headless=True)
                        page=browser.new_page(ignore_https_errors=True)
                        page.goto(BASE+"/doku.php?do=login")
                        page.locator('input[name="u"]').fill("fixture_admin")
                        page.locator('input[name="p"]').fill(admin_password)
                        page.locator('input[name="p"]').press("Enter")
                        page.wait_for_load_state("load")
                        # Observe the real script load; a generic visibility assertion
                        # alone obscures blocked assets and JS initialization failures.
                        with page.expect_response(lambda response: urllib.parse.urlsplit(response.url).path==
                                                  "/lib/plugins/mcpoauth/src/admin-ui.js") as asset_response:
                            page.goto(admin_url)
                        assert asset_response.value.status==200, "Admin JavaScript failed to load"
                        from playwright.sync_api import expect
                        expect(page.locator("#mcpoauth-overview")).to_be_visible(timeout=5000)
                        expect(page.locator("#mcpoauth-tokens")).to_be_hidden(timeout=5000)
                        page.locator('#mcpoauth-admin nav a[href="#mcpoauth-config"]').click()
                        forms=page.locator('form').filter(has=page.locator('button[name="mcpoauth_action"][value="save"]'))
                        assert forms.count()==1
                        assert forms.locator('button[value="rotate"],button[value="revoke"]').count()==0
                        page.locator('input[name="callback"]').fill("https://unsaved.example.invalid/callback")
                        page.locator('#mcpoauth-admin nav a[href="#mcpoauth-tokens"]').click()
                        assert page.locator("#mcpoauth-tokens").is_visible()
                        revoke=page.locator('form').filter(has=page.locator('button[name="mcpoauth_action"][value="revoke"]'))
                        revoke.locator('button[value="revoke"]').click()
                        assert not revoke.locator('input[name="change_confirm"]').is_checked()
                        assert revoke.locator('input[name="change_confirm"]').evaluate("(el)=>!el.validity.valid")
                        revoke.locator('input[name="change_confirm"]').check()
                        revoke.locator('button[value="revoke"]').click()
                        page.wait_for_load_state("load")
                        assert page.locator('input[name="callback"]').input_value()==CALLBACK
                        assert not page.locator("#mcpoauth-new-secret").count()
                        browser.close()
                    assert (managed/"local.php").read_bytes()==saved
                    print("PASS Chromium separate token action, required confirmation and unsaved configuration isolation",flush=True)
                req(admin_url,{**payload,"sectok":csrf_for(follow)})
                assert (managed/"local.php").read_bytes()==saved,"Setup overwrote existing config"
                print("PASS wizard does not overwrite existing configuration",flush=True)
                rejected_rotate=status(req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"rotate",
                                             "sectok":csrf_for(follow)}),200,"rotation requires explicit confirmation")
                assert b'id="mcpoauth-new-secret"' not in rejected_rotate[2]
                assert (managed/"local.php").read_bytes()==saved
                rotated=status(req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"rotate",
                                             "change_confirm":"yes","sectok":csrf_for(follow)}),200,"wizard secret rotation")
                new=re.search(rb'id="mcpoauth-new-secret">([a-f0-9]{64})</code>',rotated[2])
                assert new and new.group(1).decode()!=client_secret
                assert new.group(1) not in (managed/"local.php").read_bytes()
                status(req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"revoke",
                                      "change_confirm":"yes","sectok":csrf_for(rotated)}),200,"wizard token revocation")
                final=js(status(req(ISSUER+"/oauth.php?action=metadata"),200,"wizard-created OAuth metadata"))
                assert final["scopes_supported"]==["wiki:read","wiki:media:read"],"Wizard did not default to read-only"
                status(rpc(MCP,"tools/list"),401,"wizard-created MCP denies anonymous access")

                # Portable storage: refuse any public data exposure before writing credentials.
                (wiki/"conf/mcpoauth.path").unlink()
                portable=wiki/"data/mcpoauth"
                payload["private_dir"]="@data/mcpoauth"
                page=status(req(admin_url),200,"portable setup form")
                req(admin_url,{**payload,"sectok":csrf_for(page)})
                assert not (portable/"private.pem").exists() and not (portable/"local.php").exists()
                assert not (wiki/"conf/mcpoauth.path").exists()
                print("PASS exposed portable data rejected before credentials",flush=True)
                set_data_denial(True)
                portable.mkdir(exist_ok=True)
                portable.chmod(0o755)
                sentinel=portable/"existing.txt"
                sentinel.write_text("do not modify")
                page=status(req(admin_url),200,"nonempty portable setup form")
                req(admin_url,{**payload,"sectok":csrf_for(page)})
                assert sentinel.read_text()=="do not modify"
                assert portable.stat().st_mode&0o777==0o755
                assert not (wiki/"conf/mcpoauth.path").exists()
                sentinel.unlink()
                print("PASS nonempty storage and permissions preserved",flush=True)
                page=status(req(admin_url),200,"protected portable setup form")
                created=status(req(admin_url,{**payload,"sectok":csrf_for(page)}),200,"portable automatic setup")
                m=re.search(rb'id="mcpoauth-new-secret">([a-f0-9]{64})</code>',created[2])
                assert m,"Portable secret absent"
                assert portable.stat().st_mode&0o777==0o700
                print("PASS existing empty 0755 storage automatically secured to 0700",flush=True)
                ps=m.group(1).decode()
                pcfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(portable/"local.php")))
                assert pcfg["state_dir"]=="@data/mcpoauth"
                assert (wiki/"conf/mcpoauth.path").read_text().strip()=="@data/mcpoauth/local.php"
                assert str(wiki) not in (portable/"local.php").read_text()
                assert ps not in (portable/"local.php").read_text()
                assert pcfg["enable_writes"] is False
                for ext in ("private.pem","oauth.sqlite","local.php","storage-guard.txt"):
                    status(req(BASE+"/data/mcpoauth/"+ext),403,"direct private file blocked: "+ext)
                if fpm_backend:
                    # Check the backend itself (no TLS proxy deny rule or login).
                    # Only use a synthetic sentinel for all path-normalization checks.
                    sentinel=portable/"fixture-deny.txt"
                    sentinel.write_text("fixture-private-nonsecret")
                    try:
                        for path in ("/data/mcpoauth/fixture-deny.txt","/%64ata/mcpoauth/fixture-deny.txt",
                                     "/data//mcpoauth/fixture-deny.txt","/data/mcpoauth/../mcpoauth/fixture-deny.txt",
                                     "/conf/mcpoauth.path","/lib/plugins/mcpoauth/vendor/composer/installed.json",
                                     "/lib/plugins/mcpoauth/src/bootstrap.php"):
                            for method in ("GET","HEAD"):
                                conn=http.client.HTTPConnection("127.0.0.1",18080,timeout=10)
                                try:
                                    conn.request(method,path,headers={"Host":"localhost:18443"})
                                    response=conn.getresponse();body=response.read()
                                    assert response.status in (403,404), (method,path,response.status)
                                    assert b"fixture-private-nonsecret" not in body
                                finally:conn.close()
                        print("PASS Nginx direct backend private paths, normalized aliases and HEAD denial",flush=True)
                    finally:sentinel.unlink()
                # Change settings using the real wizard, preserving the portable marker.
                original_config=(portable/"local.php").read_bytes()
                req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"save",
                    "callback":CALLBACK,"enable_writes":"yes","write_pages":"*\nplayground:mcpoauth_portable","change_confirm":"yes",
                    "sectok":csrf_for(created)})
                assert (portable/"local.php").read_bytes()==original_config,"mixed wildcard accepted"
                print("PASS mixed wildcard rejected",flush=True)
                saved=status(req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"save",
                    "callback":CALLBACK,"enable_writes":"yes","write_pages":"*","change_confirm":"yes",
                    "sectok":csrf_for(created)}),200,"portable write configuration")
                assert "'state_dir' => '@data/mcpoauth'" in (portable/"local.php").read_text()
                assert json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(portable/"local.php")))["write_pages"]==["*"]
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                pv=secrets.token_urlsafe(64)
                pch=base64.urlsafe_b64encode(hashlib.sha256(pv.encode()).digest()).decode().rstrip("=")
                pq={**q,"client_id":pcfg["client_id"],"code_challenge":pch,"state":secrets.token_hex(24)}
                consent=status(req(url(pq)),200,"portable consent")
                csrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',consent[2]).group(1).decode()
                approved=status(req(url(pq),{"csrf":csrf,"approve":"yes"}),302,"portable authorization code")
                pcode=urllib.parse.parse_qs(urllib.parse.urlparse(approved[1]["Location"]).query)["code"][0]
                pt=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":pcfg["client_id"],
                    "client_secret":ps,"redirect_uri":CALLBACK,"code":pcode,"code_verifier":pv,"resource":MCP}),200,"portable OAuth exchange"))
                token=pt["access_token"]
                ppage="playground:mcpoauth_portable"
                result(tool("core_savePage",{"page":ppage,"text":"Before migration","expected_revision":0,"expected_hash":""},token))
                result(tool("core_savePage",{"page":"another:mcpoauth_new","text":"Wiki-wide test","expected_revision":0,"expected_hash":""},token))
                assert result(tool("core_getPage",{"page":"another:mcpoauth_new"},token))=="Wiki-wide test"
                denied=tool("core_savePage",{"page":"secret:mcpoauth_denied","text":"Must fail","expected_revision":0,"expected_hash":""},token)
                rejected(denied,"wiki-wide mode respects ACL")
                assert not (wiki/"data/pages/secret/mcpoauth_denied.txt").exists()
                rejected(tool("core_savePage",{"page":ppage,"text":" ","expected_revision":0,"expected_hash":""},token),"wiki-wide blank write denied")
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                print("PASS wiki-wide creation with native ACL and deletion protection",flush=True)
                if fpm_backend:
                    # Small real pool, protected portable data, one writer and one reader.
                    # Existing 20-worker profiles remain unchanged.
                    os.killpg(proc.pid,signal.SIGTERM)
                    proc.wait(timeout=10)
                    proc=start_backend(wiki,4,logf)
                    for _ in range(40):
                        try:
                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                        except (OSError,urllib.error.URLError):pass
                        time.sleep(.25)
                    else:raise RuntimeError("Small FPM fixture startup failed")
                    import concurrent.futures
                    barrier=threading.Barrier(2)
                    def portable_write():
                        barrier.wait(timeout=10)
                        return result(tool("core_savePage",{"page":"playground:mcpoauth_small_pool",
                            "text":"Isolated portable FPM fixture","expected_revision":0,"expected_hash":""},token))
                    def portable_read():
                        barrier.wait(timeout=10)
                        return result(tool("core_getPage",{"page":ppage},token))
                    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                        write=pool.submit(portable_write);read=pool.submit(portable_read)
                        write.result(timeout=90)
                        assert read.result(timeout=90)=="Before migration"
                    assert result(tool("core_getPage",{"page":"playground:mcpoauth_small_pool"},token))=="Isolated portable FPM fixture"
                    print("PASS portable storage with four FPM workers, concurrent page read/write and static data deny",flush=True)
                    # Controlled upstream delay and two admitted public requests.
                    # Never create a saturated deadlock in the production service.
                    def delayed_native(called):
                        if called in ("core_whoAmI","core_getPage","core_savePage"):
                            time.sleep(.10)
                    latencies=[]
                    def timed(fn):
                        started=time.monotonic()
                        value=fn()
                        return value,round((time.monotonic()-started)*1000,3)
                    Proxy.native_read_hook=delayed_native
                    try:
                        for index in range(4):
                            target="playground:mcpoauth_capacity_"+str(index)
                            sync=threading.Barrier(2)
                            def write_one():
                                sync.wait(timeout=10)
                                return result(tool("core_savePage",{"page":target,"text":"Capacity fixture "+str(index),
                                    "expected_revision":0,"expected_hash":""},token))
                            def read_one():
                                sync.wait(timeout=10)
                                return result(tool("core_getPage",{"page":ppage},token))
                            with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                                a=pool.submit(timed,write_one);b=pool.submit(timed,read_one)
                                _,write_ms=a.result(timeout=90)
                                read_value,read_ms=b.result(timeout=90)
                            assert read_value=="Before migration"
                            assert result(tool("core_getPage",{"page":target},token))=="Capacity fixture "+str(index)
                            latencies.extend([write_ms,read_ms])
                    finally:Proxy.native_read_hook=None
                    # Synthetic upstream unavailability must fail closed, not mutate.
                    unavailable_page="playground:mcpoauth_capacity_unavailable"
                    Proxy.native_unavailable=True
                    try:
                        status(rpc(MCP,"tools/call",{"name":"core_getPage","arguments":{"page":ppage}},token),500,"small pool native outage read")
                        status(rpc(MCP,"tools/call",{"name":"core_savePage","arguments":{"page":unavailable_page,
                            "text":"Never written","expected_revision":0,"expected_hash":""}},token),500,"small pool native outage write")
                        assert not (wiki/"data/pages/playground/mcpoauth_capacity_unavailable.txt").exists()
                    finally:Proxy.native_unavailable=False
                    assert result(tool("core_getPage",{"page":ppage},token))=="Before migration"
                    # Linux runner only: sum resident memory of the four FPM pool workers,
                    # not a PSS measurement and not a production memory limit.
                    def descendants(pid):
                        try: children=[int(p) for p in (Path("/proc")/str(pid)/"task"/str(pid)/"children").read_text().split()]
                        except OSError:return []
                        return children+[child for p in children for child in descendants(p)]
                    worker_rss=[]
                    for pid in descendants(proc.pid):
                        try:
                            info=(Path("/proc")/str(pid)/"cmdline").read_bytes()
                            if b"php-fpm: pool fixture" not in info:continue
                            status_text=(Path("/proc")/str(pid)/"status").read_text()
                            rss=re.search(r"(?m)^VmRSS:\s+(\d+) kB$",status_text)
                            if rss:worker_rss.append(int(rss.group(1)))
                        except OSError:pass
                    ordered=sorted(latencies)
                    print("PASS small pool capacity "+json.dumps({"workers":4,"concurrent_public":2,"controlled_delay_ms":100,
                        "samples":len(ordered),"p95_ms":ordered[(95*len(ordered)+99)//100-1],"max_ms":max(ordered),
                        "worker_rss_kib":worker_rss,"rss_complete":len(worker_rss)==4,"native_failure_recovery":True}),flush=True)
                    os.killpg(proc.pid,signal.SIGTERM);proc.wait(timeout=10)
                    proc=start_backend(wiki,20,logf)
                    for _ in range(40):
                        try:
                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                        except (OSError,urllib.error.URLError):pass
                        time.sleep(.25)
                    else:raise RuntimeError("Normal FPM fixture restart failed")
                # Simulate host losing its data deny rule. Only synthetic fixture data exists.
                set_data_denial(False)
                status(rpc(MCP,"tools/list",token=token),500,"portable runtime guard blocks unprotected storage")
                set_data_denial(True)
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                # Stop all fixture workers. Create a separate offline backup and
                # restore it into a new absolute path (not just a rename).
                os.killpg(proc.pid,signal.SIGTERM)
                proc.wait(timeout=10)
                def backup_manifest(root):
                    result={}
                    for folder in ("conf","data"):
                        for path in (root/folder).rglob("*"):
                            if path.is_file() and not path.is_symlink():
                                with path.open("rb") as f:
                                    result[str(path.relative_to(root))]=(hashlib.file_digest(f,"sha256").hexdigest(),path.stat().st_mode&0o777)
                    return result
                backup=tmp/"offline-backup"
                backup.mkdir(mode=0o700)
                original=backup_manifest(wiki)
                shutil.copytree(wiki,backup/"wiki",symlinks=True)
                assert backup_manifest(backup/"wiki")==original, "offline backup content/mode mismatch"
                moved=tmp/"relocated"/"wiki"
                moved.parent.mkdir()
                shutil.copytree(backup/"wiki",moved,symlinks=True)
                assert backup_manifest(moved)==original, "restored content/mode mismatch"
                # Preserve the old source offline, never run it alongside restored tokens.
                shutil.move(str(wiki),str(tmp/"offline-source"))
                private=moved/"data/mcpoauth"
                assert private.stat().st_mode&0o777==0o700
                for name in ("local.php","private.pem","public.pem","oauth.sqlite"):
                    assert (private/name).stat().st_mode&0o077==0
                with contextlib.closing(sqlite3.connect((private/"oauth.sqlite").as_uri()+"?mode=ro",uri=True)) as db:
                    assert db.execute("PRAGMA quick_check").fetchall()==[("ok",)]
                print("PASS offline backup and restore content, permissions and SQLite quick_check",flush=True)
                proc=start_backend(moved,5,logf)
                for _ in range(40):
                    try:
                        if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                    except Exception:pass
                    time.sleep(.25)
                assert not wiki.exists()
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                assert result(tool("core_getPage",{"page":ppage},token))=="Before migration"
                print("PASS existing OAuth access token and wiki data survive relocated path",flush=True)
                pt2=js(status(req(meta["token_endpoint"],{"grant_type":"refresh_token","client_id":pcfg["client_id"],
                    "client_secret":ps,"refresh_token":pt["refresh_token"],"resource":MCP}),200,"refresh survives relocated path"))
                old_access=token
                token=pt2["access_token"]
                status(rpc(MCP,"tools/list",token=old_access),401,"restored OAuth rotation revokes previous access token")
                info=result(tool("core_getPageInfo",{"page":ppage},token))
                result(tool("core_appendPage",{"page":ppage,"text":"\nAfter migration","expected_revision":info["revision"],"expected_hash":info["hash"]},token))
                assert "After migration" in result(tool("core_getPage",{"page":ppage},token))
                print("PASS revision-checked write survives relocated path",flush=True)

                # Switch real DokuWiki locale, authenticate as admin, and inspect
                # localized controls, error handling and unchanged protocol values.
                # Restart fixture workers after changes to the highest-priority
                # wiki configuration layer, avoiding stale PHP/config state.
                local=moved/"conf/local.protected.php"
                def switch_locale(lang, debug=False):
                    nonlocal proc
                    os.killpg(proc.pid,signal.SIGTERM)
                    proc.wait(timeout=10)
                    local.write_text("<?php\n$conf['lang']="+php_string(lang)+";\n$conf['dontlog']="+php_string("" if debug else "debug")+";\n")
                    proc=start_backend(moved,5,logf)
                    for _ in range(40):
                        try:
                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:return
                        except Exception:pass
                        time.sleep(.25)
                    raise RuntimeError("Locale fixture startup failed")
                switch_locale("en", debug=True)
                debug_tools=js(status(rpc(MCP,"tools/list",token=token),200,"debug mode discovery"))["result"]["tools"]
                assert not ({"core_getMedia","core_probeMediaFile","core_openMediaPicker","core_pickerProbeMediaFile","core_inspectMediaFile","core_pickerExportMedia"} & {t["name"] for t in debug_tools})
                assert js(status(rpc(MCP,"resources/list",token=token),200,"debug mode empty resource discovery"))["result"]["resources"]==[]
                assert "error" in js(rpc(MCP,"resources/read",{"uri":"ui://mcpoauth/media-picker.html"},token))
                rejected(tool("core_getMedia",{"media":"mediaopen:binary.png"},token),"binary read blocked with native debug logging")
                switch_locale("cs")
                assert (moved/"lib/plugins/mcpoauth/lang/cs/lang.php").is_file()
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                   urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                cz=status(req(admin_url),200,"Czech administration")
                assert "Místní diagnostika".encode() in cz[2], f"locale page: {re.findall(rb'<html[^>]*>|<h[12][^>]*>.*?</h[12]>',cz[2])[:12]!r}; admin-required={b'Administrator browser login required' in cz[2]}; invalid-config={b'Existing configuration is invalid' in cz[2]}; translated-invalid={'Existující konfigurace je neplatná'.encode() in cz[2]}"
                assert "Povolit zápis wiki stránek podle ACL".encode() in cz[2]
                assert f"Nainstalovaná verze {CURRENT_VERSION}".encode() in cz[2] and f"Verze {CURRENT_VERSION} (předběžná)".encode() not in cz[2]
                assert "Přehled provozu".encode() in cz[2] and b'id="mcpoauth-tokens"' in cz[2]
                assert "Odvolat všechny současné tokeny".encode() in cz[2]
                assert b"wiki:read wiki:write" in cz[2] and b"client_secret_basic" in cz[2]
                assert b"/lib/plugins/mcpoauth/logo.svg" in cz[2]
                status(req(BASE+"/lib/plugins/mcpoauth/logo.svg"),200,"local plugin logo")
                error=status(req(admin_url,{"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"save",
                    "callback":CALLBACK,"enable_writes":"yes","write_pages":"","change_confirm":"yes","sectok":csrf_for(cz)}),200,"Czech validation error")
                assert "Režim zápisu vyžaduje výslovný seznam povolených stránek.".encode() in error[2]
                switch_locale("de")
                fallback=status(req(admin_url),200,"English plugin fallback in German wiki")
                assert b"Local diagnostics" in fallback[2]
                assert f"Installed version {CURRENT_VERSION}".encode() in fallback[2] and f"Version {CURRENT_VERSION} (preview)".encode() not in fallback[2]
                assert b"Operational overview" in fallback[2] and b"OAuth token management" in fallback[2]
                assert b'id="mcpoauth-media-targets"' in fallback[2] and b"Saved destinations:" in fallback[2]
                print("PASS Czech localization and English fallback preserve settings",flush=True)

                # Native MIME management: select, preview, confirm, backup and
                # independent readback. The unrelated native mapping remains.
                import base64 as mime_b64
                mime_local=moved/"conf/mime.local.conf"
                before_mime=b"# Preserve comments and unrelated mappings\ncustomfixture !application/octet-stream\nstl text/html # unsafe fixture mapping\n"
                mime_local.write_bytes(before_mime)
                mime_local.chmod(0o644)
                mime_form={"id":"start","do":"admin","page":"mcpoauth","sectok":csrf_for(fallback)}
                def mime_post(action,**fields):
                    return status(req(admin_url,{**mime_form,"mcpoauth_action":action,**fields}),200,"MIME "+action)
                bad=mime_post("mime_preview",**{"mime_exts[]":"php"})
                assert b"Select one or more non-ready catalog formats." in bad[2] and mime_local.read_bytes()==before_mime
                preview=mime_post("mime_preview",**{"mime_exts[]":["stl","rsc"]})
                assert b"MIME change preview" in preview[2] and b"text/html" in preview[2] and b"!text/plain" in preview[2]
                fingerprint=re.search(rb'name="mime_fingerprint" value="([a-f0-9]{64})"',preview[2]).group(1).decode()
                assert mime_local.read_bytes()==before_mime
                if os.environ.get("MCP_BROWSER_TEST")=="1":
                    from playwright.sync_api import sync_playwright
                    with sync_playwright() as pw:
                        browser=pw.chromium.launch(headless=True)
                        page=browser.new_page(ignore_https_errors=True)
                        page.goto(BASE+"/doku.php?do=login")
                        page.locator('input[name="u"]').fill("fixture_admin")
                        page.locator('input[name="p"]').fill(admin_password)
                        page.locator('input[name="p"]').press("Enter")
                        page.wait_for_load_state("load")
                        page.goto(admin_url)
                        assert not page.locator("#mcpoauth-mime").is_visible()
                        assert page.locator(".mcp-grid .mcp-stat").count()>=8
                        assert page.locator(".mcp-format-group").count()==6
                        page.locator('#mcpoauth-admin nav a[href="#mcpoauth-mime"]').click()
                        assert not page.locator("#mcpoauth-tokens").is_visible()
                        assert page.locator("#mcpoauth-mime").is_visible()
                        assert page.locator("[data-mcp-missing]").is_checked()
                        assert page.locator(".mcp-format-group[open]").count()==0
                        assert not page.locator('[data-mcp-format="png"]').is_visible()
                        page.locator("[data-mcp-search]").fill("stl")
                        assert page.locator('[data-mcp-format="stl"]').is_visible()
                        assert not page.locator('[data-mcp-format="rsc"]').is_visible()
                        page.locator("[data-mcp-search]").fill("")
                        page.locator("[data-mcp-missing]").check()
                        assert not page.locator('[data-mcp-format="png"]').is_visible()
                        page.locator("[data-mcp-missing]").uncheck()
                        assert page.locator('.mcp-format-group').filter(has=page.locator('[data-mcp-format="png"]')).is_visible()
                        page.locator('.mcp-format-group').filter(has=page.locator('[data-mcp-format="png"]')).locator("summary").click()
                        assert page.locator('[data-mcp-format="png"]').is_visible()
                        page.locator('.mcp-format-group').filter(has=page.locator('[data-mcp-format="rsc"]')).locator("summary").click()
                        page.set_viewport_size({"width":390,"height":844})
                        assert page.locator("#mcpoauth-admin").evaluate("(el)=>el.scrollWidth<=el.clientWidth+2")
                        page.set_viewport_size({"width":1280,"height":900})
                        print("PASS Chromium responsive dashboard, section navigation, MIME search and filter",flush=True)
                        page.locator('input[type="checkbox"][name="mime_exts[]"][value="stl"]').check()
                        page.locator('input[type="checkbox"][name="mime_exts[]"][value="rsc"]').check()
                        page.locator('button[value="mime_preview"]').click()
                        page.wait_for_load_state("load")
                        apply_form=page.locator("form").filter(has=page.locator('button[value="mime_apply"]'))
                        assert apply_form.locator('input[type="hidden"][name="mime_exts[]"]').count()==2
                        assert apply_form.locator('input[name="mime_fingerprint"]').input_value()==fingerprint
                        apply_form.locator('button[value="mime_apply"]').click()
                        assert apply_form.locator('input[name="mime_confirm"]').evaluate("(el)=>!el.validity.valid")
                        browser.close()
                    assert mime_local.read_bytes()==before_mime
                    print("PASS Chromium MIME selection, preview form and required confirmation",flush=True)
                data={"mime_exts[]":["stl","rsc"],"mime_fingerprint":fingerprint}
                no_confirm=mime_post("mime_apply",**data)
                assert b"Confirm the MIME configuration change." in no_confirm[2] and mime_local.read_bytes()==before_mime
                wrong_csrf=mime_post("mime_apply",**{**data,"mime_confirm":"yes","sectok":"bad"})
                assert mime_local.read_bytes()==before_mime
                mime_local.write_bytes(before_mime+b"# independent administrator edit\n")
                stale=mime_post("mime_apply",**{**data,"mime_confirm":"yes"})
                assert b"Generate a new preview." in stale[2]
                before_mime=mime_local.read_bytes()
                preview=mime_post("mime_preview",**{"mime_exts[]":["stl","rsc"]})
                data["mime_fingerprint"]=re.search(rb'name="mime_fingerprint" value="([a-f0-9]{64})"',preview[2]).group(1).decode()
                applied=mime_post("mime_apply",**{**data,"mime_confirm":"yes"})
                assert b"MIME configuration saved and read back for verification." in applied[2]
                current_mime=mime_local.read_bytes()
                assert b"# independent administrator edit\n" in current_mime and b"customfixture !application/octet-stream\n" in current_mime
                assert b"# mcpoauth previous: stl text/html # unsafe fixture mapping\n" in current_mime
                assert b"\nstl !application/octet-stream\n" in current_mime and b"\nrsc !text/plain\n" in current_mime
                assert mime_local.stat().st_mode&0o777==0o644
                backups=list((moved/"data/mcpoauth").glob("mime-backup-*.json"))
                assert len(backups)==1 and backups[0].stat().st_mode&0o777==0o600
                bkp=json.loads(backups[0].read_text())
                assert bkp["exists"] and mime_b64.b64decode(bkp["base64"])==before_mime
                assert bkp["sha256"]==hashlib.sha256(before_mime).hexdigest() and bkp["replacement_sha256"]==hashlib.sha256(current_mime).hexdigest()
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                assert {"rsc","stl"}<=set(result(tool("core_getAccessStatus",token=token))["media_formats_native_ready"])
                print("PASS MIME selected preview, CSRF, confirmation, stale state, private backup, preserved mappings and live token",flush=True)
                # Refuse symlink and hardlink without following or changing either.
                mime_other=moved/"conf/mime-other-test.conf"
                mime_local.rename(mime_other)
                mime_local.symlink_to(mime_other)
                denied_mime=mime_post("mime_preview_all")
                assert b"unsuitable for safe automatic editing" in denied_mime[2] and mime_local.is_symlink() and mime_other.read_bytes()==current_mime
                denied_manual=mime_post("mime_manual_all")
                assert b"unsuitable for safe automatic editing" in denied_manual[2] and mime_local.is_symlink()
                mime_local.unlink()
                os.link(mime_other,mime_local)
                denied_mime=mime_post("mime_preview_all")
                assert b"unsuitable for safe automatic editing" in denied_mime[2] and mime_other.read_bytes()==current_mime
                denied_manual=mime_post("mime_manual_all")
                assert b"unsuitable for safe automatic editing" in denied_manual[2] and mime_other.read_bytes()==current_mime
                mime_local.unlink();mime_other.rename(mime_local)
                # DSM-like group-writable mode: safe read-only preview, no bypass.
                mime_local.chmod(0o770)
                original=mime_local.read_bytes()
                dsm=status(req(admin_url),200,"group-writable MIME diagnostics")
                assert b"0770" in dsm[2] and b"Group writable (possible DSM ACL)" in dsm[2]
                blocked=mime_post("mime_preview_all")
                assert b"unsuitable for safe automatic editing" in blocked[2]
                manual=mime_post("mime_manual_all")
                assert b"Manual preview ready; no file changed." in manual[2]
                assert b"yaml !text/plain" in manual[2]
                assert mime_local.read_bytes()==original and mime_local.stat().st_mode&0o777==0o770
                bad=mime_post("mime_manual",**{"mime_exts[]":"php"})
                assert b"Select one or more non-ready catalog formats." in bad[2]
                mime_local.chmod(0o644)
                print("PASS DSM-like mode diagnostics, manual catalog preview and no permission bypass",flush=True)
                # DSM can report 0777 to PHP for both files even when root sees
                # 0770. Simulate the PHP view; this is not a native DSM ACL test.
                mime_base=moved/"conf/mime.conf"
                base_mode=mime_base.stat().st_mode&0o777
                base_bytes=mime_base.read_bytes()
                mime_base.chmod(0o777);mime_local.chmod(0o777)
                stat_key=lambda p: (p.stat().st_ino,p.stat().st_dev,p.stat().st_mode,p.stat().st_uid,p.stat().st_gid,p.stat().st_mtime_ns,p.stat().st_ctime_ns)
                old_stat=(stat_key(mime_base),stat_key(mime_local))
                old_backups=set((moved/"data/mcpoauth").glob("mime-backup-*.json"))
                manual=mime_post("mime_manual_all")
                assert b"Manual preview ready; no file changed." in manual[2]
                assert b"PHP reports world write bits" in manual[2]
                assert b"yaml !text/plain" in manual[2]
                assert hashlib.sha256(base_bytes).hexdigest().encode() in manual[2]
                assert hashlib.sha256(original).hexdigest().encode() in manual[2]
                assert b'name="mime_fingerprint"' not in manual[2] and b'value="mime_apply"' not in manual[2]
                selected=mime_post("mime_manual",**{"mime_exts[]":["yaml","json"]})
                assert b"Manual preview ready; no file changed." in selected[2]
                # Manual preview requires CSRF and rejects arbitrary/ready types.
                bad=mime_post("mime_manual",**{"mime_exts[]":"php"})
                assert b"Select one or more non-ready catalog formats." in bad[2]
                bad=mime_post("mime_manual",**{"mime_exts[]":"stl"})
                assert b"Select one or more non-ready catalog formats." in bad[2]
                bad=mime_post("mime_manual_all",sectok="invalid")
                assert b"Manual preview ready; no file changed." not in bad[2]
                blocked=mime_post("mime_preview_all")
                assert b"unsuitable for safe automatic editing" in blocked[2]
                blocked=mime_post("mime_apply",**{"mime_exts[]":"yaml","mime_fingerprint":"0"*64,"mime_confirm":"yes"})
                assert b"unsuitable for safe automatic editing" in blocked[2]
                assert mime_base.read_bytes()==base_bytes and mime_local.read_bytes()==original
                assert (stat_key(mime_base),stat_key(mime_local))==old_stat
                assert set((moved/"data/mcpoauth").glob("mime-backup-*.json"))==old_backups
                assert result(tool("core_whoAmI",token=token))["login"]==USER
                # Verify both snapshots' bounds and special mode checks remain.
                mime_local.write_bytes(b"x"*(1048576+1))
                denied=mime_post("mime_manual_all")
                assert b"unsuitable for safe automatic editing" in denied[2]
                mime_local.write_bytes(original)
                mime_local.chmod(0o4777)
                denied=mime_post("mime_manual_all")
                assert b"unsuitable for safe automatic editing" in denied[2]
                mime_local.chmod(0o644);mime_base.chmod(base_mode)
                print("PASS DSM-like 0777 both MIME files, bounded manual preview with hashes, no apply or metadata mutation",flush=True)
                # Create missing mappings for a completely absent local file.
                mime_local.unlink()
                preview=mime_post("mime_preview_all")
                assert b"MIME change preview" in preview[2] and not mime_local.exists()
                selections=[x.decode() for x in re.findall(rb'type="hidden" name="mime_exts\[\]" value="([a-z0-9]+)"',preview[2])]
                fingerprint=re.search(rb'name="mime_fingerprint" value="([a-f0-9]{64})"',preview[2]).group(1).decode()
                assert len(selections)>1 and "stl" in selections
                applied=mime_post("mime_apply",**{"mime_exts[]":selections,"mime_fingerprint":fingerprint,"mime_confirm":"yes"})
                assert b"MIME configuration saved and read back for verification." in applied[2]
                ready=result(tool("core_getAccessStatus",token=token))
                assert set(ready["media_formats_native_ready"])==set(ready["media_format_catalog"])
                assert len(ready["media_format_catalog"])==53
                absent=[json.loads(p.read_text()) for p in (moved/"data/mcpoauth").glob("mime-backup-*.json")]
                assert len(absent)==2 and any(not x["exists"] and x["base64"]=="" for x in absent)
                print("PASS MIME all 53 mappings ready, absent-file backup and unsafe links refused",flush=True)
                # Restore isolated fixture's initial state for unrelated migration tests.
                mime_local.unlink()

                assert b"Check for updates" in fallback[2]
                assert b"Check specific version" in fallback[2] and b'name="update_tag"' in fallback[2]
                tag_form={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"update_check_tag",
                          "update_tag":"https://evil.example.invalid/release","sectok":csrf_for(fallback)}
                invalid_tag=status(req(admin_url,tag_form),200,"invalid tag denied by admin")
                assert b"Enter a valid version" in invalid_tag[2]
                old_tag=status(req(admin_url,{**tag_form,"update_tag":"0.4.6"}),200,"older tag denied by admin")
                assert b"requested version is not newer" in old_tag[2]
                no_fingerprint=status(req(admin_url,{**tag_form,"mcpoauth_action":"update_apply","update_version":NEXT_VERSION,"update_confirm":"yes"}),200,"missing confirmation fingerprint denied")
                assert b"Release selection changed" in no_fingerprint[2]
                assert not (moved/"conf/mcpoauth-update.pending").exists()
                # Reject update actions without explicit confirmation or CSRF,
                # without contacting the public release API.
                form={"id":"start","do":"admin","page":"mcpoauth","mcpoauth_action":"update_apply","update_version":"0.4.1"}
                invalid=req(admin_url,{**form,"sectok":"bad","update_confirm":"yes"})
                assert not (moved/"conf/mcpoauth-update.pending").exists()
                unconfirmed=status(req(admin_url,{**form,"sectok":csrf_for(fallback)}),200,"update confirmation required")
                assert b"Explicit confirmation is required." in unconfirmed[2]
                with (moved/"conf/mcpoauth-update.lock").open("a+b") as held:
                    fcntl.flock(held,fcntl.LOCK_EX|fcntl.LOCK_NB)
                    status(rpc(MCP,"tools/list",token=token),503,"MCP blocked by updater lock")
                    status(req(ISSUER+"/oauth.php?action=metadata"),503,"OAuth blocked by updater lock")
                    fcntl.flock(held,fcntl.LOCK_UN)
                marker=moved/"conf/mcpoauth-update.pending"
                marker.touch()
                status(rpc(MCP,"tools/list",token=token),503,"MCP blocked after interrupted update")
                marker.unlink()
                archive=tmp/"verified-fixture-update.zip"
                for action,expected in [("install",NEXT_VERSION),("rollback",CURRENT_VERSION)]:
                    subprocess.run(["php","-d","curl.cainfo="+str(cert),str(ROOT/"tests/updater_transaction.php"),
                        str(moved),action,str(archive)],cwd=str(moved),check=True,timeout=120)
                    assert (moved/"lib/plugins/mcpoauth/VERSION").read_text().strip()==expected
                    assert result(tool("core_whoAmI",token=token))["login"]==USER
                    assert "After migration" in result(tool("core_getPage",{"page":ppage},token))
                    print("PASS existing OAuth access and page data survive "+action,flush=True)

                if os.environ.get("MCP_MIGRATION_TEST")=="1":
                    import zipfile
                    bridge_ref="427f7fc6e5cf8ce042ed11ec9e1de8a7fc476ddc"
                    roots=("VERSION","plugin.info.txt","README.md","README.en.md","composer.json","composer.lock",
                           "config.example.php","oauth.php","mcp.php","admin.php","admin.svg","logo.svg","storage-check.php")
                    def pinned_package(ref,target,dependency_archive):
                        # The unpublished bridge predates a tracked lockfile.
                        # Use the exact dependencies bundled in the SHA-256-pinned
                        # historical release, not the current candidate's vendor tree.
                        manifest=subprocess.check_output(["git","show",ref+":composer.json"],cwd=ROOT)
                        with zipfile.ZipFile(dependency_archive) as source:
                            assert manifest==source.read("mcpoauth/composer.json"), "historical bridge manifest mismatch"
                            lock=source.read("mcpoauth/composer.lock")
                            names=source.namelist()
                            assert "mcpoauth/vendor/autoload.php" in names
                            assert "mcpoauth/vendor/composer/installed.json" in names
                            assert len(names)==len(set(names)), "duplicate historical archive member"
                            subprocess.run(["git","archive","--format=zip","--prefix=mcpoauth/","-o",str(target),ref,
                                *(p for p in roots if p!="composer.lock"),"src","docs","lang"],cwd=ROOT,check=True)
                            with zipfile.ZipFile(target,"a",zipfile.ZIP_DEFLATED) as z:
                                z.writestr("mcpoauth/composer.lock",lock)
                                for info in source.infolist():
                                    if not info.filename.startswith("mcpoauth/vendor/") or info.is_dir(): continue
                                    assert ".." not in info.filename.split("/") and chr(92) not in info.filename
                                    assert ((info.external_attr>>16)&0o170000)!=0o120000, "historical vendor symlink"
                                    z.writestr(info,source.read(info))
                        with zipfile.ZipFile(target) as z:
                            assert z.read("mcpoauth/composer.json")==manifest
                            assert z.read("mcpoauth/composer.lock")==lock
                        print("PASS pinned historical bridge uses original dependency manifest and lock",flush=True)
                    stable_zip=Path(os.environ["MCP_STABLE_ZIP"]).resolve()
                    assert hashlib.sha256(stable_zip.read_bytes()).hexdigest()=="cbeb414e3bfd0d4549f723e9853334aeeaba3bebba6c3ee2dc18d1d2c1fb6fb7"
                    with zipfile.ZipFile(stable_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.3.0"
                        assert z.read("mcpoauth/composer.json")==subprocess.check_output(["git","show",bridge_ref+":composer.json"],cwd=ROOT)
                    preview_zip=Path(os.environ["MCP_PREVIEW_ZIP"]).resolve()
                    assert hashlib.sha256(preview_zip.read_bytes()).hexdigest()=="6e928fecb05cd4736e73ade1fabfc3bd7775c12db6a54b3f4e0604de4a646df0"
                    with zipfile.ZipFile(preview_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.0"
                    previous_zip=Path(os.environ["MCP_PREVIOUS_ZIP"]).resolve()
                    assert hashlib.sha256(previous_zip.read_bytes()).hexdigest()=="4a03f839d4d61172cf04859a69e9312a85137cea224687196e36cb5774193238"
                    with zipfile.ZipFile(previous_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.1"
                    diagnostic_zip=Path(os.environ["MCP_DIAGNOSTIC_ZIP"]).resolve()
                    assert hashlib.sha256(diagnostic_zip.read_bytes()).hexdigest()=="8bcd2ed68013c2bcea3ec3564e9bdb6cebb430df57a77d14c45d2fd746659e20"
                    with zipfile.ZipFile(diagnostic_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.2"
                    compat_zip=Path(os.environ["MCP_COMPAT_ZIP"]).resolve()
                    assert hashlib.sha256(compat_zip.read_bytes()).hexdigest()=="962dacea2fc8516e09ff4495ef5e65e2993e5abeedab792bd23feaf0880dabdc"
                    with zipfile.ZipFile(compat_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.3"
                    public_zip=Path(os.environ["MCP_PUBLIC_ZIP"]).resolve()
                    assert hashlib.sha256(public_zip.read_bytes()).hexdigest()=="ee50bd2e0170495f2158f324d03d990a82a2ef706b1447605d35949589d7d210"
                    with zipfile.ZipFile(public_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.4"
                    guard_zip=Path(os.environ["MCP_GUARD_ZIP"]).resolve()
                    assert hashlib.sha256(guard_zip.read_bytes()).hexdigest()=="9048f1c9128f1a1dc312bbf3ad5ab5b532008372a0d477c971f6d67e83f67368"
                    with zipfile.ZipFile(guard_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.5"
                    bridge_zip=tmp/"bridge-0.3.1.zip";pinned_package(bridge_ref,bridge_zip,stable_zip)
                    acl_zip=Path(os.environ["MCP_ACL_ZIP"]).resolve()
                    assert hashlib.sha256(acl_zip.read_bytes()).hexdigest()=="3a7ea0dd44d85adf4eb9c23bebd98d6af56e72c7a9be7373aa015a8e2cad926c"
                    with zipfile.ZipFile(acl_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.6"
                    scope_zip=Path(os.environ["MCP_SCOPE_ZIP"]).resolve()
                    assert hashlib.sha256(scope_zip.read_bytes()).hexdigest()=="aed8758d6f9967b5059605ac11ef7ddce873079e0697f018f6fd2460615c250b"
                    with zipfile.ZipFile(scope_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.7"
                    updater_zip=Path(os.environ["MCP_UPDATER_ZIP"]).resolve()
                    assert hashlib.sha256(updater_zip.read_bytes()).hexdigest()=="df6cf9392dc27c47dc51529f24f59bf4316574ca91bac602792fe2064f28931a"
                    with zipfile.ZipFile(updater_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.4.8"
                    stable050_zip=Path(os.environ["MCP_STABLE_050_ZIP"]).resolve()
                    assert hashlib.sha256(stable050_zip.read_bytes()).hexdigest()=="42c4f7c3d1a027b48f852e0576763d537cd527a9f4f5e601ca335c4a6d6d0106"
                    with zipfile.ZipFile(stable050_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.0"
                    stable051_zip=Path(os.environ["MCP_STABLE_051_ZIP"]).resolve()
                    assert hashlib.sha256(stable051_zip.read_bytes()).hexdigest()=="a0f4174249c7a6aa3151fecdd3b485fc438de93c807cd065369f8ee054d69693"
                    with zipfile.ZipFile(stable051_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.1"
                    stable052_zip=Path(os.environ["MCP_STABLE_052_ZIP"]).resolve()
                    assert hashlib.sha256(stable052_zip.read_bytes()).hexdigest()=="84b78935e09c8b75dfa099955530d98af642555fde9b6dd45cb104308a9d1aeb"
                    with zipfile.ZipFile(stable052_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.2"
                    stable053_zip=Path(os.environ["MCP_STABLE_053_ZIP"]).resolve()
                    assert hashlib.sha256(stable053_zip.read_bytes()).hexdigest()=="272f9afb17a2136e9e43b962d265a1bf02e492902b0c0523f88b94750112f8e6"
                    with zipfile.ZipFile(stable053_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.3"
                    stable054_zip=Path(os.environ["MCP_STABLE_054_ZIP"]).resolve()
                    assert hashlib.sha256(stable054_zip.read_bytes()).hexdigest()=="5aa056f15a6084a41072605097989aa9e022392061170a1aa6c4cca6278f1520"
                    with zipfile.ZipFile(stable054_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.4"
                    stable055_zip=Path(os.environ["MCP_STABLE_055_ZIP"]).resolve()
                    assert hashlib.sha256(stable055_zip.read_bytes()).hexdigest()=="17293072067bd00351d8ba26b76be5422564d13a6b6906e3ada9ca009ddb59c2"
                    with zipfile.ZipFile(stable055_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.5"
                    stable056_zip=Path(os.environ["MCP_STABLE_056_ZIP"]).resolve()
                    assert hashlib.sha256(stable056_zip.read_bytes()).hexdigest()=="8cc4e0857f7bdef434e0b9616e7ddcec9c9c0bf6945aef6fbb1ea3dcbe913538"
                    with zipfile.ZipFile(stable056_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.5.6"
                    stable060_zip=Path(os.environ["MCP_STABLE_060_ZIP"]).resolve()
                    assert hashlib.sha256(stable060_zip.read_bytes()).hexdigest()=="3145effc9cb189831e8a7f3c3855465e57cb23a1f6c143d4c7943feed11511ea"
                    with zipfile.ZipFile(stable060_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.6.0"
                    stable061_zip=Path(os.environ["MCP_STABLE_061_ZIP"]).resolve()
                    assert hashlib.sha256(stable061_zip.read_bytes()).hexdigest()=="7a3040395cf3ff7f70bb9f2af8c26dc3d0baa2254518068aca49569d78ed044e"
                    with zipfile.ZipFile(stable061_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.6.1"
                    stable062_zip=Path(os.environ["MCP_STABLE_062_ZIP"]).resolve()
                    assert hashlib.sha256(stable062_zip.read_bytes()).hexdigest()=="802349898cf46e224dc27f80e25bede5d32dff4b4c3d261d754302f658297f77"
                    with zipfile.ZipFile(stable062_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.6.2"
                    stable063_zip=Path(os.environ["MCP_STABLE_063_ZIP"]).resolve()
                    assert hashlib.sha256(stable063_zip.read_bytes()).hexdigest()=="d1dfa63933fea09df04c5ffaed0b20cb77f2d6a3486ae38b821dd9c688279ca9"
                    with zipfile.ZipFile(stable063_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.6.3"
                    stable064_zip=Path(os.environ["MCP_STABLE_064_ZIP"]).resolve()
                    assert hashlib.sha256(stable064_zip.read_bytes()).hexdigest()=="42d76e0996278c7bb333e2967ab57035592764d69b107503299781edc1770075"
                    with zipfile.ZipFile(stable064_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.6.4"
                    stable070_zip=Path(os.environ["MCP_STABLE_070_ZIP"]).resolve()
                    assert hashlib.sha256(stable070_zip.read_bytes()).hexdigest()=="6b0f37b4a27ca863fc253e1e125a9ea064763fb4dc94e16057d35c59042d0af9"
                    with zipfile.ZipFile(stable070_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.7.0"
                    stable071_zip=Path(os.environ["MCP_STABLE_071_ZIP"]).resolve()
                    assert hashlib.sha256(stable071_zip.read_bytes()).hexdigest()=="51f2877e9cd0ebfa6445a5ec65c60bcf6d688ce110f5f31915aa0202f33ffd1f"
                    with zipfile.ZipFile(stable071_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.7.1"
                    stable072_zip=Path(os.environ["MCP_STABLE_072_ZIP"]).resolve()
                    assert hashlib.sha256(stable072_zip.read_bytes()).hexdigest()=="9ad0b59c77a682f295a490ec1858c827f5ca7eacbe97ef8d3584e163c2c76f0f"
                    with zipfile.ZipFile(stable072_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.7.2"
                    stable073_zip=Path(os.environ["MCP_STABLE_073_ZIP"]).resolve()
                    assert hashlib.sha256(stable073_zip.read_bytes()).hexdigest()=="53c1467fa0bc3dd08d6e5cbf968cce10fb04ee63418a84be92d8e42f787b25c2"
                    with zipfile.ZipFile(stable073_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.7.3"
                    stable080_zip=Path(os.environ["MCP_STABLE_080_ZIP"]).resolve()
                    assert re.fullmatch(r"[a-f0-9]{64}",os.environ["MCP_STABLE_080_SHA256"])
                    assert hashlib.sha256(stable080_zip.read_bytes()).hexdigest()==os.environ["MCP_STABLE_080_SHA256"]
                    with zipfile.ZipFile(stable080_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.8.0"
                    stable081_zip=Path(os.environ["MCP_STABLE_081_ZIP"]).resolve()
                    assert re.fullmatch(r"[a-f0-9]{64}",os.environ["MCP_STABLE_081_SHA256"])
                    assert hashlib.sha256(stable081_zip.read_bytes()).hexdigest()==os.environ["MCP_STABLE_081_SHA256"]
                    with zipfile.ZipFile(stable081_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.8.1"
                    # Test the actual release version, with the locked candidate dependencies.
                    # Published numeric updaters cannot parse RC versions. Preserve
                    # the original migration regression against the exact published
                    # 0.8.2 and separately test the candidate's offline transition.
                    migration_target="0.8.2"
                    candidate_zip=Path(os.environ["MCP_STABLE_082_ZIP"]).resolve()
                    assert hashlib.sha256(candidate_zip.read_bytes()).hexdigest()=="39d0a2a1158251f12ecacec57be2738c79a98d2e680643eb1ab7077225c55d54"
                    with zipfile.ZipFile(candidate_zip) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"0.8.2"
                    rc_zip=tmp/f"candidate-{CURRENT_VERSION}.zip"
                    with zipfile.ZipFile(rc_zip,"w",zipfile.ZIP_DEFLATED) as z:
                        for f in (*roots,"action.php","remote.php"):
                            if f=="VERSION":
                                z.writestr("mcpoauth/VERSION",CURRENT_VERSION+"\n")
                            elif f=="plugin.info.txt":
                                z.write(ROOT/f,"mcpoauth/"+f)
                            else:
                                z.write(ROOT/f,"mcpoauth/"+f)
                        for d in ("src","docs","lang","vendor"):
                            for f in (ROOT/d).rglob("*"):
                                assert not f.is_symlink()
                                if f.is_file():z.write(f,"mcpoauth/"+str(f.relative_to(ROOT)))
                    # Replace only the disposable fixture's plugin code with the
                    # pinned original while all fixture PHP workers are stopped.
                    os.killpg(proc.pid,signal.SIGTERM)
                    proc.wait(timeout=10)
                    root=moved/"lib/plugins/mcpoauth"
                    # The preceding native update/rollback keeps previous.json.
                    # Numeric-only historical updaters correctly refuse an RC
                    # pointer. Archive that unrelated disposable transaction
                    # before starting the pinned historical migration chain.
                    state_dir=moved/"data/mcpoauth"
                    preserved=[state_dir/n for n in ("local.php","private.pem","public.pem","oauth.sqlite")]
                    preserved.append(moved/"conf/mcpoauth.path")
                    state_hashes={p:hashlib.sha256(p.read_bytes()).hexdigest() for p in preserved}
                    updates=state_dir/"updates"
                    archived_updates=tmp/"candidate-transaction-updates"
                    assert not (moved/"conf/mcpoauth-update.pending").exists()
                    assert updates.is_dir() and not updates.is_symlink() and not archived_updates.exists()
                    previous=updates/"previous.json"
                    assert previous.is_file() and not previous.is_symlink()
                    pointer=json.loads(previous.read_text())
                    assert pointer["version"]==CURRENT_VERSION, "unexpected candidate rollback pointer"
                    backup=updates/pointer["backup"]
                    assert backup.is_dir() and (backup/"code/VERSION").read_text().strip()==CURRENT_VERSION
                    updates.rename(archived_updates)
                    assert not updates.exists()
                    assert json.loads((archived_updates/"previous.json").read_text())==pointer
                    assert all(hashlib.sha256(p.read_bytes()).hexdigest()==h for p,h in state_hashes.items())
                    print("PASS candidate rollback backup isolated from historical migration; OAuth state unchanged",flush=True)
                    shutil.rmtree(root)
                    with zipfile.ZipFile(stable_zip) as z:z.extractall(root.parent)
                    (moved/"conf/mcpoauth-media.lock").unlink(missing_ok=True)
                    proc=start_backend(moved,5,logf)
                    for _ in range(40):
                        try:
                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                        except Exception:pass
                        time.sleep(.25)
                    assert result(tool("core_whoAmI",token=token))["login"]==USER
                    legacy_token=None
                    def package_files(package):
                        with zipfile.ZipFile(package) as z:
                            return {i.filename[len("mcpoauth/"):]:hashlib.sha256(z.read(i)).hexdigest()
                                    for i in z.infolist() if not i.is_dir()}
                    def locked_psr7(package):
                        with zipfile.ZipFile(package) as z:
                            lock=json.loads(z.read("mcpoauth/composer.lock"))
                            return next(p["version"] for p in lock["packages"] if p["name"]=="guzzlehttp/psr7")
                    old_files=package_files(stable081_zip)
                    new_files=package_files(candidate_zip)
                    obsolete_vendor={p for p in old_files.keys()-new_files.keys() if p.startswith("vendor/")}
                    assert locked_psr7(stable081_zip)=="2.13.6"
                    assert locked_psr7(candidate_zip)=="3.6.0"
                    assert obsolete_vendor and any(p.startswith("vendor/ralouphie/getallheaders/") for p in obsolete_vendor)
                    assert any(p.startswith("vendor/symfony/polyfill-php82/") for p in new_files.keys()-old_files.keys())
                    print("PASS real PSR-7 package transition requires removal of",len(obsolete_vendor),"vendor files",flush=True)
                    for mode,from_v,to_v,package in [
                        ("deny","0.3.0","0.8.1",stable081_zip),
                        ("install","0.3.0","0.3.1",bridge_zip),
                        ("install","0.3.1","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.3.1",stable081_zip),
                        ("install","0.3.1","0.4.0",preview_zip),
                        ("install","0.4.0","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.0",stable081_zip),
                        ("install","0.4.0","0.4.1",previous_zip),
                        ("install","0.4.1","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.1",stable081_zip),
                        ("install","0.4.1","0.4.2",diagnostic_zip),
                        ("install","0.4.2","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.2",stable081_zip),
                        ("install","0.4.2","0.4.3",compat_zip),
                        ("install","0.4.3","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.3",stable081_zip),
                        ("install","0.4.3","0.4.4",public_zip),
                        ("install","0.4.4","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.4",stable081_zip),
                        ("install","0.4.4","0.4.5",guard_zip),
                        ("install","0.4.5","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.5",stable081_zip),
                        ("install","0.4.5","0.4.6",acl_zip),
                        ("install","0.4.6","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.6",stable081_zip),
                        ("install","0.4.6","0.4.7",scope_zip),
                        ("install","0.4.7","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.7",stable081_zip),
                        ("install","0.4.7","0.4.8",updater_zip),
                        ("install","0.4.8","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.4.8",stable081_zip),
                        ("install","0.4.8","0.5.0",stable050_zip),
                        ("install","0.5.0","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.0",stable081_zip),
                        ("install","0.5.0","0.5.1",stable051_zip),
                        ("install","0.5.1","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.1",stable081_zip),
                        ("install","0.5.1","0.5.2",stable052_zip),
                        ("install","0.5.2","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.2",stable081_zip),
                        ("install","0.5.2","0.5.3",stable053_zip),
                        ("install","0.5.3","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.3",stable081_zip),
                        ("install","0.5.3","0.5.4",stable054_zip),
                        ("install","0.5.4","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.4",stable081_zip),
                        ("install","0.5.4","0.5.5",stable055_zip),
                        ("install","0.5.5","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.5",stable081_zip),
                        ("install","0.5.5","0.5.6",stable056_zip),
                        ("install","0.5.6","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.5.6",stable081_zip),
                        ("install","0.5.6","0.6.0",stable060_zip),
                        ("install","0.6.0","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.6.0",stable081_zip),
                        ("install","0.6.0","0.6.1",stable061_zip),
                        ("install","0.6.1","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.6.1",stable081_zip),
                        ("install","0.6.1","0.6.2",stable062_zip),
                        ("install","0.6.2","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.6.2",stable081_zip),
                        ("install","0.6.2","0.6.3",stable063_zip),
                        ("install","0.6.3","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.6.3",stable081_zip),
                        ("install","0.6.3","0.6.4",stable064_zip),
                        ("install","0.6.4","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.6.4",stable081_zip),
                        ("install","0.6.4","0.7.0",stable070_zip),
                        ("install","0.7.0","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.7.0",stable081_zip),
                        ("install","0.7.0","0.7.1",stable071_zip),
                        ("install","0.7.1","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.7.1",stable081_zip),
                        ("install","0.7.1","0.7.2",stable072_zip),
                        ("install","0.7.2","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.7.2",stable081_zip),
                        ("install","0.7.2","0.7.3",stable073_zip),
                        ("install","0.7.3","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.7.3",stable081_zip),
                        ("install","0.7.3","0.8.0",stable080_zip),
                        ("deny_restored","0.8.0",migration_target,candidate_zip),
                        ("install","0.8.0","0.8.1",stable081_zip),
                        ("rollback","0.8.1","0.8.0",stable081_zip),
                        ("install","0.8.0","0.8.1",stable081_zip),
                        ("install","0.8.1",migration_target,candidate_zip),
                        ("rollback",migration_target,"0.8.1",candidate_zip),
                        ("install","0.8.1",migration_target,candidate_zip),
                    ]:
                        subprocess.run(["php","-d","curl.cainfo="+str(cert),str(ROOT/"tests/updater_migration.php"),
                            str(moved),mode,from_v,to_v,str(package)],cwd=str(moved),check=True,timeout=120)
                        expected=from_v if mode in ("deny","deny_restored") else to_v
                        assert (root/"VERSION").read_text().strip()==expected
                        if expected in ("0.8.1",migration_target):
                            actual={str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest()
                                    for f in root.rglob("*") if f.is_file() and f!=root/"manager.dat"}
                            expected_files=old_files if expected=="0.8.1" else new_files
                            assert actual==expected_files, ("installed package differs",expected)
                            assert all((root/p).is_file()==(expected=="0.8.1") for p in obsolete_vendor)
                            print("PASS exact installed dependency tree and obsolete vendor state",expected,flush=True)
                        # Code and Composer dependency replacement requires a fresh
                        # PHP runtime. Never require requests from stale workers.
                        print("Migration: restarting PHP before discovery",expected,flush=True)
                        os.killpg(proc.pid,signal.SIGTERM)
                        proc.wait(timeout=10)
                        proc=start_backend(moved,5,logf)
                        for attempt in range(40):
                            try:
                                if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                            except Exception:pass
                            time.sleep(.25)
                        else:raise RuntimeError("Migration PHP workers failed to restart")
                        assert result(tool("core_whoAmI",token=token))["login"]==USER
                        assert "After migration" in result(tool("core_getPage",{"page":ppage},token))
                        ns={t["name"] for t in js(status(rpc(MCP,"tools/list",token=token),200,"migration tools list after restart"))["result"]["tools"]}
                        assert ("core_listMedia" in ns)==(expected in ("0.4.0","0.4.1","0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target)), (expected,sorted(ns))
                        assert ("core_probeMediaFile" in ns)==(expected in ("0.4.0","0.4.1","0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert ("core_openMediaPicker" in ns)==(expected in ("0.4.1","0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert ("core_inspectMediaFile" in ns)==(expected in ("0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert not ({"core_uploadMedia","core_uploadMediaFile","core_uploadMediaFiles"} & ns)
                        assert "core_deletePage" not in ns, "Upgrade must not enable page deletion"
                        assert ("core_getMediaInventory" in ns)==(expected in ("0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target)), (expected,sorted(ns))
                        assert not ({"core_copyMedia","core_moveMedia","core_preflightMediaUpload","core_preflightMediaMove"} & ns), "Upgrade must not enable media writes"
                        assert ("core_pickerExportMedia" in ns)==(expected in ("0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert ("core_appendMediaLinks" in ns)==(expected in ("0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert ("core_getAccessStatus" in ns)==(expected in ("0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert (root/"action.php").exists()==(expected in ("0.4.0","0.4.1","0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        assert (root/"remote.php").exists()==(expected in ("0.4.0","0.4.1","0.4.2","0.4.3","0.4.4","0.4.5","0.4.6","0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target))
                        if expected=="0.4.6" and mode=="install":
                            # Obtain a real legacy access token from the published v0.4.6,
                            # not a mocked token or one minted with the new implementation.
                            opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                               urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                            req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                            lv=secrets.token_urlsafe(64)
                            lq={**pq,"scope":"wiki:read wiki:write","state":secrets.token_hex(24),
                                "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(lv.encode()).digest()).decode().rstrip("=")}
                            lc=status(req(url(lq)),200,"published v0.4.6 legacy consent")
                            lcsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',lc[2]).group(1).decode()
                            lg=status(req(url(lq),{"csrf":lcsrf,"approve":"yes"}),302,"published legacy OAuth grant")
                            lcode=urllib.parse.parse_qs(urllib.parse.urlparse(lg[1]["Location"]).query)["code"][0]
                            legacy_token=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":pcfg["client_id"],
                                "client_secret":ps,"redirect_uri":CALLBACK,"code":lcode,"code_verifier":lv,"resource":MCP}),200,"published legacy token"))["access_token"]
                            assert result(tool("core_getMediaInfo",{"media":"mediaopen:sample.txt"},legacy_token))["id"]=="mediaopen:sample.txt"
                        if expected in ("0.4.7","0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target) and legacy_token is not None:
                            legacy_status=result(tool("core_getAccessStatus",token=legacy_token))
                            assert set(legacy_status["granted_scopes"])=={"wiki:read","wiki:write"}
                            assert "After migration" in result(tool("core_getPage",{"page":ppage},legacy_token))
                            legacy_denied=tool("core_getMediaInfo",{"media":"mediaopen:sample.txt"},legacy_token)
                            assert legacy_denied["result"]["isError"] and "wiki:media:read" in legacy_denied["result"]["_meta"]["mcp/www_authenticate"][0]
                            if expected in ("0.4.8","0.5.0","0.5.1","0.5.2","0.5.3","0.5.4","0.5.5","0.5.6","0.6.0","0.6.1","0.6.2","0.6.3","0.6.4","0.7.0","0.7.1","0.7.2","0.7.3","0.8.0","0.8.1",migration_target):
                                lr=js(status(rpc(MCP,"resources/list",token=legacy_token),200,"legacy token resource discovery after upgrade"))["result"]["resources"]
                                assert [r["uri"] for r in lr]==["ui://mcpoauth/media-picker.html"]
                                lc=js(status(rpc(MCP,"resources/read",{"uri":lr[0]["uri"]},legacy_token),200,"legacy token static template after upgrade"))["result"]["contents"][0]
                                if expected==migration_target:
                                    with zipfile.ZipFile(candidate_zip) as z:
                                        assert lc["text"]==z.read("mcpoauth/src/media-picker.html").decode()
                                else:
                                    with zipfile.ZipFile(stable081_zip if expected=="0.8.1" else stable080_zip if expected=="0.8.0" else stable073_zip if expected=="0.7.3" else stable072_zip if expected=="0.7.2" else stable071_zip if expected=="0.7.1" else stable070_zip if expected=="0.7.0" else stable064_zip if expected=="0.6.4" else stable063_zip if expected=="0.6.3" else stable062_zip if expected=="0.6.2" else stable061_zip if expected=="0.6.1" else stable060_zip if expected=="0.6.0" else stable056_zip if expected=="0.5.6" else stable055_zip if expected=="0.5.5" else stable054_zip if expected=="0.5.4" else stable053_zip if expected=="0.5.3" else stable052_zip if expected=="0.5.2" else stable051_zip if expected=="0.5.1" else stable050_zip if expected=="0.5.0" else updater_zip) as z:
                                        assert lc["text"]==z.read("mcpoauth/src/media-picker.html").decode()
                            print("PASS real v0.4.6 access token survives upgrade without implicit media-read escalation",flush=True)
                        print("PASS runtime discovery and code layout after mandatory PHP restart",expected,flush=True)
                    print("PASS actual pinned v0.3.0 to bridge to candidate and rollback with existing token",flush=True)
                    print("PASS actual published v0.4.0 to v0.8.1 and rollback with existing token and picker discovery",flush=True)
                    print("PASS actual published v0.4.1 to v0.8.1 and rollback with existing token and diagnostic discovery",flush=True)
                    print("PASS actual published v0.4.2 to v0.8.1 and rollback with existing token",flush=True)
                    print("PASS actual published v0.4.3 to v0.8.1 and rollback with existing token in exact mode",flush=True)
                    print("PASS actual published v0.4.4 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.4.5 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.4.6 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.4.7 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.4.8 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.5.0 to v0.8.1 and rollback",flush=True)
                    print("PASS actual published v0.5.1 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.5.2 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.5.3 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.5.4 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.5.5 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.5.6 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.6.0 to v0.8.1 and rollback with legacy defaults",flush=True)
                    print("PASS actual published v0.6.1 to v0.8.1 and rollback with deletion disabled",flush=True)
                    print("PASS actual published v0.6.2 to v0.8.1 and rollback with deletion disabled",flush=True)
                    print("PASS actual published v0.6.3 to v0.8.1 and rollback with wildcard deletion disabled",flush=True)
                    print("PASS actual published v0.6.4 to v0.8.1 and rollback with OAuth state preserved",flush=True)
                    print("PASS actual published v0.7.0 to v0.8.1 and rollback with OAuth state preserved",flush=True)
                    print("PASS actual published v0.7.1 to v0.8.1 and rollback with OAuth state preserved",flush=True)
                    print("PASS actual published v0.7.2 to v0.8.1 and rollback with OAuth state preserved",flush=True)
                    print("PASS actual published v0.7.3 to v0.8.1 and rollback with OAuth state preserved",flush=True)

                    print("PASS actual published v0.8.0 to v0.8.1 and rollback with OAuth state preserved",flush=True)

                    print(f"PASS actual published v0.8.1 to published v{migration_target} with PSR-7 3.6.0, exact rollback and repeated upgrade",flush=True)

                    # Stable 0.8.2 deliberately rejects an RC tag/archive. Prove
                    # denial without changing its code or OAuth state.
                    published_rc=Path(os.environ["MCP_PUBLISHED_RC1_ZIP"]).resolve()
                    assert hashlib.sha256(published_rc.read_bytes()).hexdigest()=="33bfc3769f36a0ae99dec7c141d266deeab8b97ec890b98aef7f2287a0132dde"
                    with zipfile.ZipFile(published_rc) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"1.0.0-rc.1"
                    before_rc=package_files(candidate_zip)
                    subprocess.run(["php","-d","curl.cainfo="+str(cert),str(ROOT/"tests/updater_migration.php"),
                        str(moved),"deny_rc","0.8.2","1.0.0-rc.1",str(published_rc)],cwd=str(moved),check=True,timeout=120)
                    assert {str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest()
                            for f in root.rglob("*") if f.is_file() and f!=root/"manager.dat"}==before_rc
                    # The actual build supplied by CI must match every source/package
                    # file from this independently assembled fixture, not just VERSION.
                    assert re.fullmatch(r"(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})",CURRENT_VERSION)
                    numeric_candidate=Path(os.environ["MCP_NUMERIC_CANDIDATE_ZIP"]).resolve()
                    with zipfile.ZipFile(numeric_candidate) as z:
                        assert z.read("mcpoauth/VERSION").strip()==CURRENT_VERSION.encode("ascii")
                    numeric_manifest=package_files(numeric_candidate)
                    assert numeric_manifest==package_files(rc_zip)
                    print("PASS exact numeric CI candidate matches independently assembled source manifest",flush=True)
                    # A strictly disposable final-version rehearsal, NOT a release
                    # candidate or a production ZIP. Only version metadata changes.
                    final_fixture=tmp/"fixture-final-1.0.0.zip"
                    with zipfile.ZipFile(published_rc) as source, zipfile.ZipFile(final_fixture,"w",zipfile.ZIP_DEFLATED) as target:
                        for info in source.infolist():
                            if info.is_dir(): continue
                            data=source.read(info)
                            if info.filename=="mcpoauth/VERSION":
                                data=b"1.0.0\n"
                            elif info.filename=="mcpoauth/plugin.info.txt":
                                assert data.count(b"v1.0.0-rc.1")==1
                                data=data.replace(b"v1.0.0-rc.1",b"v1.0.0")
                            target.writestr(info,data)
                    original_manifest=package_files(published_rc)
                    final_manifest=package_files(final_fixture)
                    assert original_manifest.keys()==final_manifest.keys()
                    assert {p for p in original_manifest if original_manifest[p]!=final_manifest[p]}=={"VERSION","plugin.info.txt"}
                    # Offline, exact-tree replacement with real published backup.
                    # Never apply this to a running wiki or use a production token.
                    stable100=Path(os.environ["MCP_STABLE_100_ZIP"]).resolve()
                    assert hashlib.sha256(stable100.read_bytes()).hexdigest()=="156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa"
                    with zipfile.ZipFile(stable100) as z:
                        assert z.read("mcpoauth/VERSION").strip()==b"1.0.0"
                    baselines=[(rc_zip,CURRENT_VERSION),(candidate_zip,"0.8.2"),(rc_zip,CURRENT_VERSION)]
                    if tuple(map(int,CURRENT_VERSION.split(".")))>(1,0,0):
                        baselines.append((stable100,"1.0.0"))
                    immediate=None
                    if os.environ.get("MCP_IMMEDIATE_PREDECESSOR_ZIP"):
                        prior=os.environ["MCP_IMMEDIATE_PREDECESSOR_VERSION"]
                        immediate=Path(os.environ["MCP_IMMEDIATE_PREDECESSOR_ZIP"]).resolve()
                        assert re.fullmatch(r"[a-f0-9]{64}",os.environ["MCP_IMMEDIATE_PREDECESSOR_SHA256"])
                        assert hashlib.sha256(immediate.read_bytes()).hexdigest()==os.environ["MCP_IMMEDIATE_PREDECESSOR_SHA256"]
                        with zipfile.ZipFile(immediate) as z:
                            assert z.read("mcpoauth/VERSION").decode("ascii").strip()==prior
                        if prior!="1.0.0":
                            baselines.append((immediate,prior))
                    baselines.append((published_rc,"1.0.0-rc.1"))
                    for archive,expected in baselines:
                        os.killpg(proc.pid,signal.SIGTERM)
                        proc.wait(timeout=10)
                        state_files=[moved/"data/mcpoauth"/n for n in ("local.php","private.pem","public.pem","oauth.sqlite")]
                        state_files.append(moved/"conf/mcpoauth.path")
                        before_state={f:hashlib.sha256(f.read_bytes()).hexdigest() for f in state_files}
                        shutil.rmtree(root)
                        with zipfile.ZipFile(archive) as z:z.extractall(root.parent)
                        assert {str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest()
                                for f in root.rglob("*") if f.is_file()}==package_files(archive)
                        assert all(hashlib.sha256(f.read_bytes()).hexdigest()==h for f,h in before_state.items())
                        proc=start_backend(moved,5,logf)
                        for attempt in range(40):
                            try:
                                if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                            except Exception:pass
                            time.sleep(.25)
                        else:raise RuntimeError("RC offline replacement restart failed")
                        assert result(tool("core_getAccessStatus",token=token))["version"]==expected
                        assert result(tool("core_whoAmI",token=token))["login"]==USER
                        assert "After migration" in result(tool("core_getPage",{"page":ppage},token))
                        rejected(tool("core_getPage",{"page":"secret:private"},token),"RC transition preserves forbidden ACL")
                        assert set(result(tool("core_getAccessStatus",token=legacy_token))["granted_scopes"])=={"wiki:read","wiki:write"}
                        print("PASS offline exact code replacement, OAuth state and ACL",expected,flush=True)
                        # Rehearse both supported starting points, using their
                        # actual published code. Keep both candidate and fixture isolated.
                        if archive in (candidate_zip,published_rc,stable100,immediate):
                            baseline_manifest=package_files(archive)
                            # Keep the original metadata-only fixture regression and
                            # additionally exercise the exact built numerical candidate.
                            rehearsals=[(numeric_candidate,numeric_manifest,"actual numeric CI ZIP",CURRENT_VERSION)]
                            if archive in (candidate_zip,published_rc):
                                rehearsals.insert(0,(final_fixture,final_manifest,"historical metadata-only fixture","1.0.0"))
                            for tested_archive,tested_manifest,label,target_version in rehearsals:
                                for mode,from_v,to_v,expected_manifest in (
                                    ("install",expected,target_version,tested_manifest),
                                    ("rollback",target_version,expected,baseline_manifest),
                                    ("install",expected,target_version,tested_manifest),
                                    ("rollback",target_version,expected,baseline_manifest),
                                ):
                                    subprocess.run(["php","-d","curl.cainfo="+str(cert),str(ROOT/"tests/updater_migration.php"),
                                        str(moved),mode,from_v,to_v,str(tested_archive)],cwd=str(moved),check=True,timeout=120)
                                    assert {str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest()
                                            for f in root.rglob("*") if f.is_file() and f!=root/"manager.dat"}==expected_manifest
                                    os.killpg(proc.pid,signal.SIGTERM)
                                    proc.wait(timeout=10)
                                    proc=start_backend(moved,5,logf)
                                    for attempt in range(40):
                                        try:
                                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                                        except Exception:pass
                                        time.sleep(.25)
                                    else:raise RuntimeError("Final-version rehearsal restart failed")
                                    assert result(tool("core_getAccessStatus",token=token))["version"]==to_v
                                    assert result(tool("core_whoAmI",token=token))["login"]==USER
                                    assert "After migration" in result(tool("core_getPage",{"page":ppage},token))
                                    rejected(tool("core_getPage",{"page":"secret:private"},token),"final rehearsal preserves forbidden ACL")
                                    assert set(result(tool("core_getAccessStatus",token=legacy_token))["granted_scopes"])=={"wiki:read","wiki:write"}
                                    print("PASS published baseline native final-version rehearsal",label,mode,from_v,to_v,flush=True)
                                print("PASS published baseline native update and exact rollback repeated",label,expected,flush=True)
                    print("PASS published baselines and numeric candidate offline replacement; native update and rollback",flush=True)

                    # Production-style first preparation in an existing wiki with
                    # page write token and no guard. All data is disposable.
                    lock=moved/"conf/mcpoauth-media.lock"
                    pending=moved/"conf/mcpoauth-media.pending"
                    assert not lock.exists() and not pending.exists()
                    local=moved/"data/mcpoauth/local.php"
                    old_config=local.read_bytes()
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                    baseform={"id":"start","do":"admin","page":"mcpoauth"}
                    prepare={**baseform,"mcpoauth_action":"media_prepare","media_prepare_confirm":"yes"}
                    req(admin_url,{**prepare,"sectok":"bad"})
                    assert not lock.exists() and not pending.exists()
                    print("PASS non-admin guard preparation blocked",flush=True)
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":"fixture_admin","p":admin_password})
                    gp=status(req(admin_url),200,"media guard preparation form")
                    csrf=csrf_for(gp)
                    assert b'Prepare media storage' in gp[2]
                    req(admin_url,{**prepare,"sectok":"bad"})
                    assert not lock.exists() and not pending.exists()
                    no_confirm=status(req(admin_url,{**baseform,"mcpoauth_action":"media_prepare","sectok":csrf}),200,"guard preparation confirmation required")
                    assert b"Confirm media guard preparation." in no_confirm[2]
                    assert not lock.exists() and not pending.exists()
                    # Simulate the v0.4.5 failure before any coordination lock exists.
                    pending.touch();pending.chmod(0o660)
                    diag=status(req(admin_url),200,"stranded marker diagnostics")
                    assert b"mode 0660" in diag[2] and b"Lock file: absent" in diag[2]
                    # POSIX extension on CI verifies actual owner; no repair of
                    # existing coordination lock or unverified marker is allowed.
                    assert b"Prepare media storage" in diag[2]
                    prep=status(req(admin_url,{**prepare,"sectok":csrf_for(diag)}),200,"admin repairs marker and prepares lock")
                    assert lock.is_file() and pending.is_file() and lock.stat().st_mode&0o777==0o600 and pending.stat().st_mode&0o777==0o600
                    inode=lock.stat().st_ino
                    assert local.read_bytes()==old_config
                    assert b"awaiting PHP restart and activation" in prep[2]
                    prep=status(req(admin_url,{**prepare,"sectok":csrf}),200,"preparation idempotent")
                    assert lock.stat().st_ino==inode and pending.exists()
                    assert result(tool("core_whoAmI",token=token))["login"]==USER
                    names={t["name"] for t in js(rpc(MCP,"tools/list",token=token))["result"]["tools"]}
                    assert not ({"core_getMediaDigest","core_uploadMedia","core_uploadMediaFile"} & names)
                    cfgsave={**baseform,"mcpoauth_action":"save","callback":CALLBACK,"enable_writes":"yes","write_pages":"*",
                        "media_write_ids":"mediawrite:guard-setup.png","media_file_mode":"public","media_file_hosts":"",
                        "change_confirm":"yes","sectok":csrf}
                    blocked=status(req(admin_url,cfgsave),200,"pending guard blocks media policy enablement")
                    assert b"Not prepared" in blocked[2] and local.read_bytes()==old_config
                    activate={**baseform,"mcpoauth_action":"media_activate","sectok":csrf}
                    unconfirmed=status(req(admin_url,activate),200,"restart confirmation required")
                    assert b"Confirm full drain and PHP restart." in unconfirmed[2] and pending.exists()
                    rollback=status(req(admin_url,{**baseform,"mcpoauth_action":"update_rollback","update_confirm":"yes","sectok":csrf}),200,"pending preparation blocks rollback")
                    assert b"Finish pending media guard activation" in rollback[2]
                    # Actually drain and restart the entire isolated PHP process group.
                    os.killpg(proc.pid,signal.SIGTERM)
                    proc.wait(timeout=10)
                    proc=start_backend(moved,5,logf)
                    for attempt in range(40):
                        try:
                            if req(ISSUER+"/oauth.php?action=metadata")[0]==200:break
                        except Exception:pass
                        time.sleep(.25)
                    else:raise RuntimeError("Guard preparation restart failed")
                    gp=status(req(admin_url),200,"pending guard survives restart")
                    activate["sectok"]=csrf_for(gp)
                    with lock.open("r+b") as held:
                        fcntl.flock(held,fcntl.LOCK_SH|fcntl.LOCK_NB)
                        busy=status(req(admin_url,{**activate,"media_restart_confirm":"yes"}),200,"guard activation refuses concurrent request")
                        assert b"Activation not performed" in busy[2] and pending.exists()
                        fcntl.flock(held,fcntl.LOCK_UN)
                    ready=status(req(admin_url,{**activate,"media_restart_confirm":"yes"}),200,"guard activation after real restart")
                    assert not pending.exists() and lock.stat().st_ino==inode and local.read_bytes()==old_config
                    assert b"Guard active." in ready[2]
                    assert result(tool("core_whoAmI",token=token))["login"]==USER
                    saved=status(req(admin_url,{**cfgsave,"sectok":csrf_for(ready)}),200,"media policy after activation")
                    newcfg=json.loads(command("php","-r",'echo json_encode(require $argv[1]);',str(local)))
                    assert newcfg["media_write_ids"]==["mediawrite:guard-setup.png"] and newcfg["media_file_public_https"] is True
                    status(rpc(MCP,"tools/list",token=token),401,"media policy still revokes old token")
                    opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPSHandler(context=ctx),
                                                       urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                    req(BASE+"/doku.php",{"id":"start","do":"login","u":USER,"p":PASSWORD})
                    gv=secrets.token_urlsafe(64)
                    gq={**pq,"scope":"wiki:read wiki:write wiki:media:read wiki:media:write","state":secrets.token_hex(24),
                        "code_challenge":base64.urlsafe_b64encode(hashlib.sha256(gv.encode()).digest()).decode().rstrip("=")}
                    gc=status(req(url(gq)),200,"prepared guard OAuth consent")
                    gcsrf=re.search(rb'name="csrf" value="([a-f0-9]+)"',gc[2]).group(1).decode()
                    ga=status(req(url(gq),{"csrf":gcsrf,"approve":"yes"}),302,"prepared guard OAuth grant")
                    gcode=urllib.parse.parse_qs(urllib.parse.urlparse(ga[1]["Location"]).query)["code"][0]
                    gt=js(status(req(meta["token_endpoint"],{"grant_type":"authorization_code","client_id":pcfg["client_id"],
                        "client_secret":ps,"redirect_uri":CALLBACK,"code":gcode,"code_verifier":gv,"resource":MCP}),200,"prepared guard token"))["access_token"]
                    ga_status=result(tool("core_getAccessStatus",token=gt))
                    assert set(ga_status["granted_scopes"])=={"wiki:read","wiki:write","wiki:media:read","wiki:media:write"} and ga_status["file_upload_authorized"]
                    uploaded=result(tool("core_uploadMedia",upload_args("mediawrite:guard-setup.png",first),gt))
                    assert uploaded["ok"] and (moved/"data/media/mediawrite/guard-setup.png").read_bytes()==first
                    print("PASS web-only staged guard, real restart, exclusive activation and authorized media upload",flush=True)




            finally:
                if attachment is not None:
                    attachment.shutdown();attachment.server_close()
                server.shutdown();server.server_close()
                with contextlib.suppress(ProcessLookupError):os.killpg(proc.pid,signal.SIGTERM)
                proc.wait(timeout=10)
                # Fixture uses synthetic data only. Log tail helps diagnose CI.
                if log.exists():print(log.read_text()[-6000:],flush=True)

if __name__=="__main__":
    main()
