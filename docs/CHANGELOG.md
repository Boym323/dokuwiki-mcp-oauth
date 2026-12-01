# Přehled změn – DokuWiki MCP OAuth

**Čeština** | [English](CHANGELOG.en.md)

[Úvod](../README.md) · [Vydání na GitHubu](https://github.com/Boym323/dokuwiki-mcp-oauth/releases)

Významné změny jsou řazené od nejnovějších. Čísla verzí odpovídají semantickému verzování. Data níže označují sloučení příslušného kódu do hlavní větve; sama o sobě nepotvrzují dostupnost instalačního ZIP. Vydání do v0.2.8 byla předběžná; v0.3.0 je první stabilní verze. Úspěšné CI nenahrazuje ověření skutečného ChatGPT klienta, hostingu a nezávislou bezpečnostní kontrolu.

## Nevydáno

- Experimentální import přílohy přes OpenAI fileParams, nejvýše 8 MiB, explicitní HTTPS hostitelé, kontrola veřejné IPv4 a připnutí DNS, žádná přesměrování. Privátní intent nese pouze načtené bajty a SHA-256, nikoli dočasnou URL. Přímý inline přenos stále 64 KiB. Nové ověření SHA-256 velké přílohy a nativní odkaz ke stažení s nezávislým ACL prohlížeče. Skutečný host ChatGPT vyžaduje staging ověření.

- Experimentální mediální mutace: nahrání, náhrada, obnova a mazání s výslovným seznamem ID a samostatným OAuth rozsahem wiki:media:write. Výchozí režim vypnut. Privátní jednorázové intenty, společný zámek nativních požadavků, nativní ACL, SHA-256, historie, atomická tvorba bez přepsání, konzervativní kontrola referencí. Vyžaduje přípravu zámku při odstavené wiki a ověření konkrétního hostingu; žádné stabilní vydání.

- Vyhledávání příloh podle doslovné části ID, s omezením hloubky a stránkováním výsledků filtrovaných nativními ACL. Opraven test historie: používá dvě platné PNG revize namísto TXT, které Mort výchozí konfigurací zakazuje.

- Rozpracované čtení příloh do 64 KiB v Base64 s kontrolou revize, velikosti a SHA-256; při zapnutém nativním debug logu je binární čtení blokováno. Historie vrací pouze ID, revizi, typ a změnu velikosti; odkazy pouze v rozsahu viditelném uživateli. Zápis a mazání zůstávají zakázány; klientský přenos souborů není ověřen.

### Přidáno
- První rozpracovaná iterace správy příloh: nativní výpis a metadata pouze pro ověřovanou verzi Mort 2026-07-14c, s omezením argumentů a zachováním identity a ACL. Mediální zápisy zůstávají zakázány. Před nasazením nutné integrační ověření ACL a dostupnosti nativních nástrojů.

## v0.3.0 – 2026-12-01

### Stabilní vydání
- První stabilní vydání po úspěšném produkčním ověření v0.2.8 na Synology a ChatGPT dne 1. 12. 2026. Funkční kód, závislosti a formát úložiště zůstávají beze změny. Aktualizovány verze, dokumentace a publikační workflow (bez příznaku prerelease).
- Produkční test: účet MCP bez administrátorských oprávnění, vytvoření, čtení, doplnění a úprava testovací stránky, načtení všech tří revizí, odmítnutí zastaralé revize, nesprávného hashe a prázdného zápisu. Existující dokumentace beze změny.
- Základ v0.2.8: [CI č. 274](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46684316294), 160 hlášení PASS včetně Chromium, PKCE, obnovy tokenu, ACL, migrace a rollbacku. Publikace v0.3.0 je podmíněna opakováním celého CI.

### Aktualizace a omezení
- Aktualizujte přes administraci MCP OAuth; nevyžaduje nové klíče, změnu klienta ani nové nastavení oprávnění. ZIP a SHA-256 jsou publikovány společně. Každé nasazení ověřte samostatně; nezávislý bezpečnostní audit zatím neproběhl. Obnova tokenu, zakázané ACL a migrace byly samostatně testovány v CI, nikoli na produkčním hostingu.

## v0.2.8 – 2026-12-01

### Opraveno
- Autorizační stránka povolí v CSP `form-action` vlastní doménu a výhradně původ (HTTPS origin) registrované callback adresy. Prohlížeč tak může dokončit přesměrování po potvrzení souhlasu. Přesná callback URL, jednorázový souhlas, PKCE a ACL se nadále kontrolují; CSP ostatních odpovědí se nemění.

### Ověření a omezení
- HTTP integrační test kontroluje CSP; CI nově zahrnuje skutečný Chromium s lokálním klientem na odlišném originu, potvrzením souhlasu a výměnou kódu za token. Nejde o produkční ChatGPT ani Safari. Skutečné chování hostingu vyžaduje ověření.
- Po aktualizaci zahajte novou autorizaci. Klíče a konfigurace zůstávají zachovány.

## v0.2.7 – 2026-12-01

### Opraveno
- Autorizační souhlasy jsou samostatné, jednorázové a vázané na přihlášenou relaci a konkrétní požadavek včetně aktuální konfigurace. Nejvýše osm otevřených souhlasů, platnost deset minut. Změna pořadí parametrů nemění jejich význam.
- Formulář explicitně odesílá na ověřenou vlastní autorizační URL; uložení relace se kontroluje před zobrazením souhlasu i před vydáním kódu.

### Přidáno
- Česká a anglická obrazovka souhlasu a konkrétní diagnostické kódy pro chyby relace, CSRF, platnosti a změněných parametrů. Log obsahuje pouze pevný důvod odmítnutí, nikoli tajné údaje.

### Ověření a omezení
- Integrační pokrytí více otevřených formulářů, změny pořadí parametrů, změněného požadavku, opakovaného použití souhlasu a českého zobrazení. PKCE, kontrola Origin a ACL zůstávají zachovány. Skutečná příčina dosavadního access_denied na Synology nebyla potvrzena; vyžaduje ověření novým autorizačním pokusem.
- Aktualizace nemění uložené klíče, klienta ani OAuth databázi. Po aktualizaci zahajte novou autorizaci; staré otevřené formuláře nelze použít.

## v0.2.6 – 2026-12-01

### Opraveno
- Autorizační navigace OAuth GET již není blokována kontrolou Origin určenou pro MCP. Potvrzení souhlasu s neprůhledným Origin `null` je možné pouze s platnou relací a jednorázovým CSRF tokenem svázaným s požadavkem. Cizí explicitní Origin u POST je nadále odmítnut.
- Kontrola Host, PKCE, callback, resource a rozsahů zůstává zachována. Kontrola Origin pro MCP a tokenový endpoint se nemění; nepřidává se CORS.

### Ověření a omezení
- Integrační test simuluje navigaci z ChatGPT, neprůhledný Origin, odmítnutí cizího POST a neplatného CSRF. Skutečné připojení ChatGPT je třeba ověřit na hostingu.

## v0.2.5 – 2026-12-01

### Přidáno
- Samostatná hodnota `*` v seznamu povolených stránek umožní výslovně povolit zápis do celé wiki podle ACL účtu MCP. Prázdný seznam ani kombinace hvězdičky a ID stránek nejsou při povoleném zápisu přijaty.
- Zachovány kontroly identity, ACL, revize, hashe, zámků a zákaz mazání i administrativních nástrojů. Změna konfigurace odvolává dosavadní OAuth tokeny.

### Ověření a omezení
- Integrační test ověřuje vytvoření stránky mimo původní seznam a odmítnutí zápisu do jmenného prostoru zakázaného ACL. Skutečné připojení ChatGPT vyžaduje samostatné ověření.

## v0.2.4 – 2026-12-01

### Opraveno
- Průvodce sám nastaví oprávnění 0700 prázdného úložiště, i pokud již existuje s širšími právy. Po změně oprávnění znovu ověří přístup PHP. Nemění vlastníka ani oprávnění nadřazených nebo neprázdných adresářů; HTTP ochrana je nadále povinná.
- Rozlišení chyb vytvoření, čtení a změny oprávnění adresáře v české i anglické administraci.

### Ověření a omezení
- Regresní test předem vytvořeného prázdného adresáře 0755 a zachování neprázdného adresáře. Skutečné chování DSM ACL vyžaduje ověření na hostingu.
- Pokud ještě není OAuth nastaven, aktualizujte ověřeným ZIP přes Správce rozšíření.

### Přidáno
- Dvojjazyčný changelog s historií všech dosavadních verzí.
- Pravidla údržby a kontrola changelogu v CI; podklady pro poznámky k novým vydáním.

## v0.2.3 – 2026-12-01

### Přidáno
- Kontrola a instalace aktualizací z administrace MCP OAuth, s porovnáváním semantických verzí, zobrazením změn a výslovným potvrzením správce.
- Kontrola SHA-256, velikosti a struktury ZIP; pevný zdroj GitHub Releases.
- Záloha kódu v chráněném úložišti, obnova při chybě kopírování a ruční návrat k předchozí verzi.
- Zámek požadavků a příznak nedokončené aktualizace; český a anglický návod k obnově.

### Ověření a omezení
- CI č. 147: nativní instalátor DokuWiki Mort, simulované selhání, aktualizace na testovací 0.2.4 a návrat; konfigurace, klíče, SQLite a existující OAuth přístup zůstaly zachovány.
- První instalace aktualizátoru je ruční. Další aktualizace vyžadují PHP Zip a funkční chráněné úložiště. SHA-256 ze stejného vydání není nezávislý podpis. Při pádu PHP může být nutná ruční obnova kódu; data OAuth se nevracejí.
- [PR #5](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/5) · [CI č. 147](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46664744007)

## v0.2.2 – 2026-12-01

### Přidáno
- České a anglické administrační rozhraní včetně známých validačních chyb; anglická varianta pro ostatní jazyky.
- Vlastní SVG logo a podklady pro registraci v katalogu DokuWiki.

### Změněno
- Název, autor a popis pluginu; dokumentace aktualizovaná pro nové rozhraní.

### Ověření a omezení
- CI č. 114: česká administrace, překlady chyb, anglická náhradní varianta a původní OAuth a migrační testy.
- Veřejná registrace v katalogu nebyla provedena. Při kontrole historie nebyl tag v0.2.2 dostupný; záznam vychází ze sloučeného PR, nikoli z ověřeného release balíčku.
- [PR #4](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/4) · [CI č. 114](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46660223986)

## v0.2.1 – 2026-12-01

### Přidáno
- Přenositelné úložiště `@data/mcpoauth` s relativním konfiguračním ukazatelem.
- Netajné kontrolní požadavky před vytvořením klíčů a průběžná kontrola ochrany úložiště.
- Dvojjazyčný postup migrace při zachování veřejné URL; kompatibilita s externím úložištěm z v0.2.0.

### Ověření a omezení
- CI č. 86: přesun testovací wiki na jinou absolutní cestu, zachování OAuth tokenu, jeho obnova a revizně kontrolovaný zápis.
- Při úložišti uvnitř datové složky je nutné zakázat veškerý HTTP přístup na proxy i backendu. Kontroly pluginu nenahrazují ochranu všech aliasů webovým serverem.
- [PR #3](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/3) · [CI č. 86](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46658316227)

## v0.2.0 – 2026-12-01

### Přidáno
- Průvodce v administraci DokuWiki s automatickým generováním RSA klíčů, OAuth klienta, tajného a šifrovacího klíče a získáním nativního tokenu.
- Jednorázové zobrazení tajného klíče, jeho výměna, odvolání současných tokenů a lokální diagnostika.
- Nastavení omezeného zápisu a seznamu povolených stránek přes administraci.

### Ověření a omezení
- CI č. 42: přístup správce, CSRF, soukromé úložiště, zachování existující konfigurace a revokace.
- Ruční generování klíčů již není nutné při funkčních oprávněních PHP. Původní postup používá externí soukromý adresář.
- [PR #2](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/2) · [CI č. 42](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46652264534)

## v0.1.0 – 2026-12-01

### Přidáno
- První samostatný doplněk pro přímé HTTPS/OAuth připojení k původnímu MCP pluginu bez tunelu.
- OAuth autorizační kód s PKCE S256, metadata autorizačního serveru a chráněného zdroje, souhlas účtem DokuWiki a SQLite stav tokenů.
- Čtení ve výchozím režimu, volitelný zápis do povolených stránek s kontrolou ACL, revize a hashe; blokování mazání a administrativních operací.
- Ruční konfigurace, instalační návod, testy a sestavení ZIP s Composer závislostmi.

### Ověření a omezení
- CI č. 25: OAuth, bezpečnostní regrese a integrace DokuWiki Mort.
- Předběžná verze, ruční tvorba klíčů a konfigurace. Reálné připojení ChatGPT nebylo ověřeno.
- [PR #1](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/1) · [CI č. 25](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46649110742)
