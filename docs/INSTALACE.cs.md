# Instalace DokuWiki MCP OAuth (Synology / DSM)

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**Historická ověřená základna je [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), publikované 7. 12. 2026.** Používejte pouze zveřejněný instalační ZIP s ověřeným SHA-256. Nové nasazení nejprve ověřte v izolovaném prostředí; viz [akceptace](RELEASE_READINESS.cs.md).

**Čeština** | [English](INSTALL.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [ChatGPT](CHATGPT.cs.md) · [Diagnostika](DIAGNOSTIKA.cs.md)

## 0. Stav a architektura

Používejte nejnovější ověřený stabilní release; historické příklady v tomto návodu popisují v1.0.0. PHP 8.4 a DokuWiki Mort jsou testovány v CI. Začněte na izolované kopii wiki bez citlivých dat. Nezapínejte produkční zápisy před ověřením vlastního nasazení.

ChatGPT → HTTPS/OAuth → mcpoauth → HTTPS/Bearer → stávající plugin mcp → DokuWiki ACL.

Není potřeba tunel, další Docker ani LXC. Původní plugin mcp a běžné přihlašování do wiki zůstávají zachovány. Rozšíření mcpoauth používá jediný registrovaný OAuth klient a jediný nakonfigurovaný neadministrátorský účet DokuWiki.

## 1. Předpoklady

- DokuWiki Mort 2026-07-14c; stávající MCP plugin 2026-08-04.
- PHP 8.4 FPM s curl, pdo_sqlite, openssl, mbstring a JSON; FPM pool musí mít kapacitu pro vnořené HTTPS požadavky na původní MCP. Samotné dva workery nestačí při souběhu více požadavků; omezte souběh na proxy nebo vyhraďte dostatečnou kapacitu.
- HTTPS certifikát, veřejná doména, přístup správce na Synology a reverse proxy.
- Neadministrátorský účet (např. mcp_agent), skupina mcp, povolené Remote API pro @mcp; průvodce nativní API token získá nebo vytvoří. Ruční konfigurace vyžaduje existující platný token.
- Záloha wiki a konfigurace. Nezveřejňujte tokeny, klíče, hesla ani soukromé stránky na GitHubu.

V DSM otevřete Web Station → příslušný webový portál a PHP profil. Ověřte skutečnou cestu kořenového adresáře, verzi a rozšíření PHP a uživatele příslušného FPM poolu. CLI a FPM mohou mít odlišné konfigurace; samotný výpis CLI proto není důkazem konfigurace webu.

Příklad orientačního zjištění přes SSH:

```sh
command -v php php84 openssl
ps aux | grep '[p]hp-fpm'
```

Po výběru skutečné binárky PHP 8.4:

```sh
"$PHP" -v
"$PHP" -m | grep -Ei 'curl|PDO|pdo_sqlite|openssl|mbstring|json'
```

Proměnnou PHP nastavte na ověřenou absolutní cestu binárky. Neinstalujte veřejně přístupný phpinfo.php.

## 2. Instalace rozšíření

1. Otevřete [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases).
2. Otevřete poslední stabilní vydání na GitHubu a stáhněte instalační ZIP a příslušný SHA-256 soubor shodné verze. Názvy níže jsou historický příklad v1.0.0. Pokud release nebo asset ještě není dostupný, nepoužívejte automatický zdrojový ZIP; chybí mu vendor.
3. Stáhněte oba soubory a ověřte SHA-256. Na macOS lze použít shasum -a 256 -c, na Linuxu sha256sum -c.
4. V DokuWiki → Administrace → Správce rozšíření → Ruční instalace nahrajte ověřený ZIP. Případně použijte adresu release assetu, pokud správce rozšíření podporuje instalaci přes URL. Po instalaci ověřte, že existuje lib/plugins/mcpoauth/plugin.info.txt a lib/plugins/mcpoauth/vendor/autoload.php.
5. Ponechte původní mcp plugin nainstalovaný a funkční.

URL instalačního balíčku (používejte pouze pokud je skutečně uveden na stránce vydání):

https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v1.0.0/mcpoauth-v1.0.0.zip

**Doporučeno:** použijte [průvodce v1.0.0 v administraci](PRUVODCE.cs.md) pro vytvoření klíčů a nastavení OAuth. Výchozí přenositelné úložiště `@data/mcpoauth` vyžaduje [ochranu datového adresáře a pravidla migrace](MIGRACE.cs.md). Pokud průvodce uspěje, přeskočte část 3 a pokračujte nastavením reverse proxy a kontrolami připojení.

## 3. Alternativa: ruční soukromá konfigurace

Následující příkazy jsou šablona, nikoliv univerzální DSM skript. Nastavte skutečné hodnoty WIKI_ROOT, STATE_DIR, PHP, FPM_USER a FPM_GROUP podle Web Station. STATE_DIR musí ležet mimo všechny veřejné webové kořeny a aliasy. Použijte nový prázdný adresář; nepřegenerovávejte existující klíče bez plánované revokace. Příkazy spouštějte v administrátorském SSH shellu (bash/sh); na macOS se přihlaste přes SSH.

```sh
# PŘÍKLADY, upravte podle své instalace:
WIKI_ROOT=/volume1/web/dokuwiki
STATE_DIR=/volume1/mcpoauth-private
PHP=/usr/local/bin/php84
FPM_USER=http
FPM_GROUP=http

# Ověřte cesty a identitu; při chybě nepokračujte.
test -f "$WIKI_ROOT/inc/init.php"
test -f "$WIKI_ROOT/lib/plugins/mcpoauth/vendor/autoload.php"
"$PHP" -v
id "$FPM_USER"
# Stavový adresář nesmí již existovat s funkční konfigurací.
test ! -e "$STATE_DIR"
```

Výsledky všech kontrol vyhodnoťte ručně. Pokud některá neprojde, příkazy níže nespouštějte. Ověřte i omezení open_basedir a případná DSM ACL.

```sh
umask 077
mkdir -m 700 "$STATE_DIR"
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 \
  -out "$STATE_DIR/private.pem"
openssl pkey -in "$STATE_DIR/private.pem" -pubout \
  -out "$STATE_DIR/public.pem"
cp "$WIKI_ROOT/lib/plugins/mcpoauth/config.example.php" "$STATE_DIR/local.php"
chmod 600 "$STATE_DIR/private.pem" "$STATE_DIR/public.pem" "$STATE_DIR/local.php"
```

V bezpečném lokálním terminálu vytvořte náhodný tajný klíč OAuth klienta:

```sh
openssl rand -hex 32
```

Výsledek uložte do správce hesel. Jedině tento původní secret se zadává do formuláře ChatGPT. Pro získání jeho hash použijte příkaz níže a zadejte secret do skrytého vstupu, nikoliv do příkazové řádky:

```bash
read -r -s -p 'OAuth client secret: ' CLIENT_SECRET
printf '\n'
printf '%s' "$CLIENT_SECRET" | "$PHP" -r \
  'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset CLIENT_SECRET
```

Samostatně vytvořte druhý náhodný klíč (encryption_key), také pomocí openssl rand -hex 32. Nepoužívejte stejnou hodnotu pro oba účely. Výstupy patří pouze do místního správce hesel/soukromé konfigurace, nikoliv do veřejných logů nebo chatu.

Pomocí místního editoru upravte STATE_DIR/local.php. Příklad pro wiki v kořeni vlastní domény:

```php
<?php
return [
    'issuer' => 'https://wiki.example.invalid/lib/plugins/mcpoauth',
    'resource' => 'https://wiki.example.invalid/lib/plugins/mcpoauth/mcp.php',
    'upstream' => 'https://wiki.example.invalid/lib/plugins/mcp/mcp.php',
    'user' => 'mcp_agent',
    'upstream_token' => 'REPLACE_WITH_NATIVE_DOKUWIKI_TOKEN',
    'client_id' => 'chatgpt-dokuwiki',
    'client_secret_hash' => 'REPLACE_WITH_GENERATED_PASSWORD_HASH',
    'redirect_uri' => 'REPLACE_WITH_EXACT_CHATGPT_CALLBACK',
    'state_dir' => '/volume1/mcpoauth-private',
    'encryption_key' => 'REPLACE_WITH_SEPARATE_RANDOM_SECRET',
    'enable_writes' => false,
    'write_pages' => ['playground:mcpoauth_test'],
];
```

Nahraďte všechny zástupné hodnoty. URL zpětného volání zkopírujte přesně z formuláře ChatGPT podle [návodu](CHATGPT.cs.md). Nepoužívejte wildcard ani odhadnutou adresu.

Potom nastavte vlastníka a ukazatel do konfigurace:

```sh
"$PHP" -l "$STATE_DIR/local.php"
chown "$FPM_USER:$FPM_GROUP" "$STATE_DIR" "$STATE_DIR/"*.pem "$STATE_DIR/local.php"
chmod 700 "$STATE_DIR"
chmod 600 "$STATE_DIR/"*.pem "$STATE_DIR/local.php"
printf '%s\n' "$STATE_DIR/local.php" > "$WIKI_ROOT/conf/mcpoauth.path"
chown root:"$FPM_GROUP" "$WIKI_ROOT/conf/mcpoauth.path"
chmod 640 "$WIKI_ROOT/conf/mcpoauth.path"
```

Pokud SSH účet nemá oprávnění, použijte odpovídající administrátorský postup DSM. Nikdy nenastavujte chmod 777. Ověřte čitelnost konfigurace pro FPM a nepřístupnost ze všech webových aliasů. Při chybě nepovolujte veřejný provoz.

## 4. Reverse proxy / Nginx Proxy Manager

### Volitelný profil omezení požadavků (nevydáno)

Příklad pro správce Nginx: [kontext http](examples/nginx-rate-http.conf), [kontext server](examples/nginx-rate-server.conf). Jde o výchozí hodnoty pro izolované ověření, nikoliv automatické nastavení NPM. Omezuje společně OAuth a MCP per klient i souhrnně; kanonické akce token a authorize mají navíc vlastní přísnější limit. Nginx a PHP mohou odlišně zpracovat duplicitní či kódované parametry, proto jsou společné limity na celé cestě OAuth povinné. Na nativní interní MCP a guard úložiště se tyto limity nevztahují. Klíče používají adresu skutečného peeru; případný real_ip nastavte výhradně pro explicitně důvěryhodné proxy. Nikdy nedůvěřujte libovolné X-Forwarded-For.

Příklad používá odmítnutí 429 s Retry-After: 1 a Cache-Control: no-store; po opakovaném omezení použít delší backoff, mutaci neopakovat naslepo. Adresy s NAT mohou sdílet limit. Při instalaci v podadresáři, alternativních přepisech a location s vlastním limit_req upravte profil a ověřte, že všechny dosažitelné cesty jsou omezené a nevzniká přímý přístup mimo edge. Zvlášť nastavte souběh podle počtu PHP workerů, velikost těla a důvěryhodné směrování; rychlost požadavků nezaručuje dostupnost dlouhých přenosů. Před nasazením ověřte nginx -t, OAuth consent/refresh, běžné MCP včetně příloh a obnovu po omezení. Neaktivujte neověřenou konfiguraci na produkci. Izolovaný test používá stejná pravidla se syntetickým backendem i se skutečnou DokuWiki/PHP-FPM: nový consent, token, refresh, přenos přílohy s kontrolou SHA-256, souběžná odmítnutí 401/429 a zotavení. Neprokazuje produkční kapacitu ani chování skutečného ChatGPT klienta.


Pro wiki v kořeni domény přidejte do stávajícího Proxy Hostu dva přesné interní přepisy. Například v Advanced konfiguraci, pokud je vložena v kontextu server:

```nginx
location = /.well-known/oauth-authorization-server/lib/plugins/mcpoauth {
    rewrite ^ /lib/plugins/mcpoauth/oauth.php?action=metadata? last;
}
location = /.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php {
    rewrite ^ /lib/plugins/mcpoauth/oauth.php?action=resource-metadata? last;
}
```

Přepis last musí předat zpracování existujícímu proxy location pro DokuWiki. Nejde o přesměrování klienta a nezpřístupňuje MCP anonymně. U wiki v podadresáři změňte obě cesty. Nezdvojujte existující location bloky. Konkrétní NPM konfigurace se liší; před použitím ověřte vygenerovanou konfiguraci pomocí nginx -t v prostředí běžícího NPM a až potom ji aplikujte. Zachovejte veřejný Host a HTTPS, omezte počet současných požadavků, rychlost požadavků a velikost těla. Neposílejte CORS wildcard. Přístup k nativnímu MCP ponechte chráněný. V produkci vypněte logování těl, autorizačních hlaviček a citlivých OAuth query parametrů.

## 5. Kontroly před připojením

Z vlastního počítače a podle možností také ze Synology ověřte HTTPS. Nahraďte doménu skutečnou adresou:

```sh
BASE=https://wiki.example.invalid
curl -fsS "$BASE/.well-known/oauth-authorization-server/lib/plugins/mcpoauth"
curl -fsS "$BASE/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php"
curl -sS -i -X POST \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' \
  "$BASE/lib/plugins/mcpoauth/mcp.php"
```

První dva požadavky vrátí HTTP 200 s JSON metadaty. Třetí musí vrátit HTTP 401 a WWW-Authenticate s resource_metadata. HTTP 200 s nástroji bez tokenu je důvod instalaci ihned zastavit. Nepoužívejte curl -k.

Na serveru musí fungovat i HTTPS cesta k původnímu mcp.php; ověřte DNS, certifikační autority a hairpin NAT. Nový plugin volá původní MCP přes tuto adresu a nesmí vypnout TLS validaci.

Pokračujte [nastavením ChatGPT](CHATGPT.cs.md).

## 6. Bezpečné odstavení

Nejdříve zablokujte nové požadavky na mcpoauth na proxy, vypněte rozšíření a odstraňte/bezpečně přemístěte conf/mcpoauth.path. Ověřte, že endpoint již neposkytuje nástroje. Původní mcp a obsah wiki nemažte. Při podezření na kompromitaci odvolejte nativní token, změňte OAuth client secret, odvolejte tokeny a v odstaveném prostředí bezpečně vyměňte soukromé klíče a databázi tokenů. Pouhé vrácení staré konfigurace není spolehlivá revokace; staré tokeny mohou opět odpovídat dřívějšímu nastavení.
