"""Focused Apache/native TLS/UID probe alongside the complete Nginx-FPM suite.

Only run on a disposable Linux CI runner, with the synthetic wiki and FPM
created by dokuwiki_smoke.py. The main HTTPS proxy remains for race injection.
No production configuration, credentials or external network access.
"""
import contextlib
import http.client
import json
import os
from pathlib import Path
import ssl
import subprocess
import tempfile
import time

def check_apache(wiki,state,cert,key,token,native,user,issuer,mcp):
    root=wiki.parent.resolve()
    assert root.name.startswith("mcpoauth-integration-") and wiki.parent==root
    assert state.parent==root and cert.parent==root and key.parent==root
    assert os.geteuid()!=0 and not wiki.is_symlink() and not state.is_symlink()
    web_uid=int(subprocess.check_output(["id","-u","www-data"],text=True))
    assert web_uid!=os.geteuid()
    sentinel=wiki/"data/fixture-apache-deny.txt"
    probe=wiki/"fixture-apache-sapi.php"
    assert not sentinel.exists() and not probe.exists()
    sentinel.write_text("synthetic-apache-deny-marker")
    sentinel.chmod(0o644)
    probe.write_text("""<?php header('Content-Type: application/json');
echo json_encode(['sapi'=>PHP_SAPI,'uid'=>posix_geteuid(),
'version'=>PHP_VERSION,'https'=>($_SERVER['HTTPS']??'')==='on',
'cached'=>function_exists('opcache_is_script_cached')&&opcache_is_script_cached(__FILE__),
'opcache'=>function_exists('opcache_get_status')&&((opcache_get_status(false)['opcache_enabled']??false)===true),
'auth_absent'=>!isset($_SERVER['HTTP_AUTHORIZATION'])&&!isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])&&!isset($_SERVER['PHP_AUTH_USER']),
'auth_matches'=>($_SERVER['HTTP_AUTHORIZATION']??null)==='Bearer fixture-header-probe']);""")
    probe.chmod(0o644)
    def request(path,method="GET",body=None,bearer=None,origin=None,host="localhost:18443"):
        # TLS is terminated by Apache itself. Explicit Host retains the
        # fixture's OAuth authority on the separate loopback test listener.
        headers={"Host":host}
        if bearer:headers["Authorization"]="Bearer "+bearer
        if origin:headers["Origin"]=origin
        if body is not None:headers["Content-Type"]="application/json"
        conn=http.client.HTTPSConnection("localhost",18444,
            context=ssl.create_default_context(cafile=str(cert)),timeout=30)
        try:
            conn.request(method,path,body=body,headers=headers)
            res=conn.getresponse()
            return res.status,res.read()
        finally:conn.close()
    def call(name,args=None,bearer=token,path="/lib/plugins/mcpoauth/mcp.php"):
        data=json.dumps({"jsonrpc":"2.0","id":1,"method":"tools/call",
            "params":{"name":name,"arguments":args or {}}}).encode()
        code,raw=request(path,"POST",data,bearer)
        assert code==200, (name,code)
        return json.loads(raw)
    def ok(reply):
        assert reply["result"]["isError"] is False
        return reply["result"]["content"][0]["text"]
    changed=[]
    try:
        # Traverse only the synthetic parent. Never relax state or key modes.
        for directory in (root,wiki):
            subprocess.run(["setfacl","-m","u:www-data:--x",str(directory)],check=True)
            changed.append(directory)
        subprocess.run(["sudo","-n","-u","www-data","test","-r",str(sentinel)],check=True)
        for private in (state/"local.php",state/"private.pem"):
            subprocess.run(["sudo","-n","-u","www-data","test","!","-r",str(private)],check=True)
        with tempfile.TemporaryDirectory(prefix="apache-native-",dir=root) as tmp:
            tmp=Path(tmp)
            conf=tmp/"httpd.conf"
            modules="\n".join(f"LoadModule {name}_module /usr/lib/apache2/modules/mod_{name}.so"
                for name in ("mpm_event","authz_core","mime","dir","proxy","proxy_fcgi","ssl"))
            conf.write_text(f"""ServerRoot /etc/apache2
ServerName localhost
Listen 127.0.0.1:18444 https
PidFile "{tmp}/httpd.pid"
DefaultRuntimeDir "{tmp}"
ErrorLog "{tmp}/error.log"
LogLevel warn
{modules}
User www-data
Group www-data
Timeout 120
ProxyTimeout 120
ProxyRequests Off
SSLEngine on
SSLProtocol -all +TLSv1.2 +TLSv1.3
SSLCertificateFile "{cert}"
SSLCertificateKeyFile "{key}"
DocumentRoot "{wiki}"
TypesConfig /etc/mime.types
DirectoryIndex doku.php
LimitRequestBody 33554432
<Directory />
    Require all denied
</Directory>
<Directory "{wiki}">
    Options None
    AllowOverride None
    Require all granted
    CGIPassAuth On
    <FilesMatch "\\.php$">
        SetHandler "proxy:fcgi://127.0.0.1:19000"
    </FilesMatch>
</Directory>
<LocationMatch "^/(?:data|conf|bin|inc|vendor)(?:/|$)|^/lib/plugins/mcpoauth/vendor(?:/|$)|^/lib/plugins/mcpoauth/src(?:$|/(?!admin-ui\\.js$))|/\\.">
    Require all denied
</LocationMatch>
""")
            apache=["sudo","-n","/usr/sbin/apache2","-f",str(conf)]
            subprocess.run(apache+["-t"],check=True)
            proc=subprocess.Popen(apache+["-DFOREGROUND"],start_new_session=True)
            try:
                for _ in range(60):
                    assert proc.poll() is None,"Apache exited before readiness"
                    try:
                        if request("/fixture-apache-sapi.php")[0]==200:break
                    except OSError:pass
                    time.sleep(.25)
                else:raise AssertionError("Apache TLS/FPM readiness timed out")
                pid=int((tmp/"httpd.pid").read_text())
                children=subprocess.check_output(["ps","-o","uid=","--ppid",str(pid)],text=True)
                assert web_uid in {int(x) for x in children.split()}, "Apache workers not under expected UID"
                code,raw=request("/fixture-apache-sapi.php")
                p=json.loads(raw)
                assert code==200 and p["sapi"]=="fpm-fcgi" and p["https"] and p["opcache"] and p["cached"],p
                assert p["uid"]==os.geteuid() and p["uid"]!=web_uid and p["auth_absent"],p
                assert p["version"]==subprocess.check_output(["php","-r","echo PHP_VERSION;"],text=True)
                code,raw=request("/fixture-apache-sapi.php",bearer="fixture-header-probe")
                assert code==200 and json.loads(raw)["auth_matches"]
                print("PASS Apache native verified TLS, distinct web/FPM UIDs, active cached PHP script and Authorization semantics",flush=True)
                status,body=request("/lib/plugins/mcpoauth/oauth.php?action=metadata")
                assert status==200 and json.loads(body)["issuer"]==issuer
                assert json.loads(body)["code_challenge_methods_supported"]==["S256"]
                rpc=b'{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
                endpoint="/lib/plugins/mcpoauth/mcp.php"
                assert request(endpoint,"POST",rpc)[0]==401
                assert request(endpoint,"POST",rpc,native)[0]==401
                assert request(endpoint,"POST",rpc,token,origin="https://untrusted.example.invalid")[0]==403
                assert request(endpoint,"POST",rpc,token,host="invalid.example.invalid")[0]==403
                assert json.loads(ok(call("core_whoAmI")))["login"]==user
                assert "Original content" in ok(call("core_getPage",{"page":"nodered"}))
                forbidden=call("core_getPage",{"page":"secret:private"})
                assert "error" in forbidden or forbidden.get("result",{}).get("isError") is True
                assert "Forbidden fixture" not in json.dumps(forbidden)
                print("PASS Apache native TLS actual OAuth bearer, identity, host/origin rejection and page ACL",flush=True)
                code,body=request("/lib/plugins/mcpoauth/src/admin-ui.js")
                assert code==200 and body==(wiki/"lib/plugins/mcpoauth/src/admin-ui.js").read_bytes()
                for path in ("/data/fixture-apache-deny.txt","/%64ata/fixture-apache-deny.txt",
                    "/data//fixture-apache-deny.txt","/data/../data/fixture-apache-deny.txt",
                    "/conf/mcpoauth.path","/lib/plugins/mcpoauth/vendor/composer/installed.json",
                    "/lib/plugins/mcpoauth/src/bootstrap.php"):
                    for method in ("GET","HEAD"):
                        code,body=request(path,method)
                        assert code in (403,404), (method,path,code)
                        assert b"synthetic-apache-deny-marker" not in body
                print("PASS Apache direct private paths, readable synthetic sentinel denied and exact public script allowlist",flush=True)
            finally:
                if proc.poll() is None:
                    # sudo forwards TERM to its child; the private pid file
                    # belongs to this disposable instance, not system Apache.
                    pidfile=tmp/"httpd.pid"
                    if pidfile.exists():
                        subprocess.run(["sudo","-n","kill","-TERM",pidfile.read_text().strip()],check=True)
                    else:proc.terminate()
                    proc.wait(timeout=15)
    finally:
        probe.unlink(missing_ok=True)
        sentinel.unlink(missing_ok=True)
        for directory in reversed(changed):
            subprocess.run(["setfacl","-x","u:www-data",str(directory)],check=True)
