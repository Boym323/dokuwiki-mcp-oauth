# Průvodce nastavením v1.0.0 bez SSH

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**Historická ověřená základna je [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), publikované 7. 12. 2026.** Používejte pouze zveřejněný instalační ZIP s ověřeným SHA-256. Nové nasazení nejprve ověřte v izolovaném prostředí; viz [akceptace](RELEASE_READINESS.cs.md).

**Čeština** | [English](SETUP.md)

[Úvod](../README.md) · [Instalace](INSTALACE.cs.md) · [ChatGPT](CHATGPT.cs.md) · [Diagnostika](DIAGNOSTIKA.cs.md)

Návod pro aktuální administraci v1.0.0. Každé nové nasazení nejprve ověřte na testovací kopii wiki a začněte pouze čtením.

## 1. Instalace

- Stáhněte instalační ZIP odpovídající poslednímu stabilnímu vydání (historický příklad: **mcpoauth-v1.0.0.zip**) z [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases), pokud je vydání dostupné. Ověřte SHA-256. Nepoužívejte Source code ZIP bez závislostí.
- Nahrajte ZIP přes Správce rozšíření DokuWiki. Původní plugin mcp ponechte aktivní. Existující konfigurace v0.1.0 zůstane zachovaná.
- Otevřete Administrace → MCP OAuth jako přihlášený správce wiki.

## 2. Průvodce

Vyplňte veřejnou HTTPS adresu wiki, přesnou callback URL z formuláře ChatGPT, existující neadministrátorský účet (např. mcp_agent) a výchozí hodnotu úložiště @data/mcpoauth nebo absolutní cestu externího soukromého adresáře. Účet musí být členem skupiny mcp s povoleným Remote API a omezenými ACL.

Přenositelné úložiště @data/mcpoauth používá datový adresář DokuWiki a vyžaduje zákaz HTTP přístupu k celé složce data. Podrobnosti a pravidla webového serveru jsou v [návodu migrace](MIGRACE.cs.md). Externí soukromý adresář musí být mimo všechny webové kořeny a aliasy. V obou případech musí být adresář prázdný, s oprávněním 0700 a zapisovatelný PHP-FPM. Plugin jej vytvoří, pokud má bezpečný existující zapisovatelný nadřazený adresář, a automaticky nastaví režim 0700 i u existujícího prázdného adresáře. Nemění vlastníka ani neprázdné adresáře. Na Synology může být potřeba vytvořit soukromou složku přes DSM File Station a nastavit oprávnění PHP-FPM; ověřte i open_basedir. Použijte skutečné prostředí, nikoli odhadnuté cesty. Neudělujte přístup všem uživatelům ani chmod 777.

Potvrďte kontrolu soukromého umístění a stiskněte Vygenerovat klíče a nastavit OAuth (Generate keys and configure OAuth). Průvodce vytvoří RSA 3072 klíče, náhodný Client ID a Client Secret, hash a samostatný šifrovací klíč, použije existující nativní API token vybraného účtu nebo jej vytvoří přes DokuWiki. Uloží konfiguraci do chráněného úložiště a ukazatel do conf; v přenositelném režimu jsou cesty relativní vůči datům wiki. SQLite vznikne při prvním použití. Původní konfiguraci nepřepíše.

Nový Client Secret se zobrazí jen v odpovědi na vytvoření nebo výměnu. Ihned ho bezpečně uložte do správce hesel. Nevkládejte jej do chatu, logů nebo issues. Další zobrazení stránky secret neukazuje. Při ztrátě použijte Rotate client secret, která zneplatní dřívější konfiguraci a tokeny.

## 3. Připojení ChatGPT

Z administračního rozhraní zkopírujte MCP server URL, Client ID a OAuth endpointy. Zadejte původní nově vygenerovaný Client Secret do ChatGPT, nikoli nativní DokuWiki token. Zvolte OAuth, uživatelem definovaný klient, client_secret_basic, PKCE S256, wiki:read a vypnuté OIDC. Callback v konfiguraci musí přesně odpovídat klientovi.

Pokud discovery selže, jsou stále potřebné dva přesné well-known přepisy v reverse proxy; návod je v [INSTALACE.cs.md](INSTALACE.cs.md#4-reverse-proxy--nginx-proxy-manager). Plugin nemění NPM ani Web Station. Ověřte TLS a dostatečnou kapacitu FPM pro vnořené požadavky. Při použití veřejné adresy musí fungovat i přístup ze serveru na vlastní doménu.

Pro autorizaci se v prohlížeči ChatGPT přihlaste do wiki účtem mcp_agent, nikoli správcem. Následujte [test čtení](CHATGPT.cs.md#4-akceptační-test-v-chatu).

## 4. Další správa

- Uložit konfiguraci (Save configuration): změna callback URL, omezených zápisů a přesného seznamu ID stránek; současné tokeny jsou revokovány. Zápisy povolujte až po testu na izolované wiki.
- Vyměnit tajný klíč klienta (Rotate client secret): vygeneruje nový secret, původní klient musí být přenastaven.
- Odvolat všechny současné tokeny (Revoke all current tokens): odvolá současné tokeny tohoto nastavení; neodvolává nativní token původního MCP. Již běžící požadavky mohou dokončit zpracování. Při incidentu nejdříve zablokujte nové požadavky na proxy.
- Místní diagnostika (Local diagnostics): kontrola PHP, instalace původního pluginu, soukromých souborů a identity nativního tokenu. Nejde o ověření veřejného HTTPS nebo klienta ChatGPT.

U v0.1.0 a v0.2.0 lze spravovat existující konfiguraci uloženou v state_dir/local.php, pokud je zapisovatelná PHP a má správná oprávnění. Jiné ruční umístění je nutné ponechat v ruční správě; průvodce ho automaticky nepřesouvá.

Pokud průvodce selže, přejděte na [diagnostiku](DIAGNOSTIKA.cs.md). Ruční tvorba klíčů zůstává jako alternativní postup, nikoli běžný požadavek.

Další verze lze instalovat z administrace: [aktualizace a obnova](AKTUALIZACE.cs.md).

Od v0.2.5 lze v poli povolených stránek zadat samotnou `*` pro všechny stránky, ke kterým má účet MCP odpovídající ACL. Pro úpravu je nutné ACL Edit, pro vytvoření Create. Mazání je standardně zakázáno. Ve zvláštním seznamu pro mazání lze povolit konkrétní přesná ID stránek nebo samotnou `*`, pokud je také zápis nastaven na `*`. Prázdný seznam mazání zakazuje. Každé volání vyžaduje konkrétní stránku a potvrzení. Zkontrolujte odkazy a historii, uložte konfiguraci a udělte nový souhlas `wiki:delete` spolu s `wiki:read` a `wiki:write`. Historie revizí se nemaže. Změna odvolá současné OAuth tokeny.

## Přehled administrace od v0.5.4

Nahoře je skutečné číslo instalované verze (bez pevného označení předběžná), stav konfigurace zápisu stránek, příloh, importu, mediálního zámku a odhad limitů. Přehled není ověření aktuálních tokenů ChatGPT ani skutečné ACL. Nastavení serveru je rozděleno do skupin, uložení odvolává tokeny. Výměna tajného klíče a odvolání tokenů mají samostatná potvrzení a neukládají rozepsané změny. Po instalaci/rollbacku restartujte všechny PHP workery a otevřete administraci znovu; starý formulář se po výměně kódu již nevykresluje.

## Přílohy a navigace

Vyberte sekci nebo Všechny sekce. Přílohy nastavte odděleně: mediální zámek připravte pouze při vypnutých mediálních zápisech, restartujte všechny PHP workery, aktivujte zámek a povolte přesná ID nebo ACL režim. Uložení konfigurace odvolá tokeny, změna MIME nikoli. V sekci MIME lze filtrovat a vybrat formáty; na DSM může být automatický zápis zablokován. Použijte [ruční náhled a ověřovací postup](MEDIA.cs.md).

## Provozní upřesnění verze 1.0.0

Verze 1.0.0: kolize čtecích mediálních nástrojů vracejí HTTP 503, Retry-After: 5 a media_guard_busy; bezpečné čtení lze opakovat po uvolnění. Zápisy při nejednoznačném výsledku neopakujte bez ověření. CLI údržbu (např. bin/indexer.php) spouštějte pod skutečným účtem PHP-FPM, nikoli jiným UID; neplatný/obsazený guard končí na STDERR s kódem 1. Zámky nikdy neodstraňujte ani neměňte za provozu. Chyba media_filesystem_mismatch znamená, že staging state_dir a cílový adresář médií neleží na stejném souborovém systému nebo stav nelze ověřit. Přesuňte úložiště schválenou offline migrací; žádný neatomický fallback. U přenositelného úložiště zajistěte statickou blokaci data na webserveru, kapacitu pro vnořené požadavky a měřte souběh na cílovém hostu. Preferujte soukromý externí state_dir mimo všechny webrooty a aliasy, na stejném filesystemu; runtime HTTPS ochranu nevypínejte.
