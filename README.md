# DokuWiki MCP OAuth

<img src="logo.svg" alt="Logo MCP OAuth" width="96" height="96">

**Čeština** | [English](README.en.md)

**Verze kódu: v0.8.1. Stav publikace a ověřené instalační balíčky najdete v GitHub Releases.**

[Vydání](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [Automatické testy](https://github.com/Boym323/dokuwiki-mcp-oauth/actions) · [Přehled změn](docs/CHANGELOG.md)

Rozšíření umožňuje připojit ChatGPT přímo k DokuWiki přes HTTPS a OAuth s PKCE, bez tunelu nebo dalšího serveru či kontejneru. Cílové prostředí je DokuWiki Mort a PHP 8.4. Původní plugin MCP a běžné přihlašování do wiki zůstávají zachovány.

## Rychlé nastavení

1. Nainstalujte nejnovější ověřený stabilní release ZIP obsahující závislosti Composeru, nikoli automatický archiv zdrojového kódu.
2. Otevřete Administrace → MCP OAuth.
3. Zadejte veřejnou HTTPS adresu wiki, přesnou URL zpětného volání z ChatGPT, existující neadministrátorský účet MCP a přenositelné úložiště @data/mcpoauth (nebo externí soukromý adresář).
4. Průvodce vytvoří OAuth klienta, RSA a šifrovací klíče a získá nebo vytvoří nativní token. Tajný klíč klienta bezpečně uložte při jeho jednorázovém zobrazení.
5. Připojte ChatGPT nejprve pouze pro čtení.

SSH není potřeba, pokud PHP může vytvořit soukromý adresář a zapsat konfigurační ukazatel. Pro @data/mcpoauth je nutný zákaz HTTP přístupu k celé datové složce před generováním klíčů. Existující konfigurace se nepřepisuje. Reverse proxy může vyžadovat nastavení.

## Dokumentace

[Kompletní rozcestník](docs/README.md) · [Přispívání](CONTRIBUTING.md) · [Podpora](SUPPORT.md) · [Bezpečnost](SECURITY.md) · [Pravidla spolupráce](CODE_OF_CONDUCT.md)

Administrace pluginu se automaticky zobrazuje v češtině nebo angličtině podle jazyka wiki; ostatní jazyky používají angličtinu. [Podklady pro registraci v katalogu](docs/CATALOG.cs.md) jsou připravené, registrace zatím neproběhla.

| Návod | Obsah |
|---|---|
| [Průvodce bez SSH](docs/PRUVODCE.cs.md) | Aktuální průvodce instalací a administrací |
| [Instalace na Synology](docs/INSTALACE.cs.md) | Předpoklady, alternativní ruční konfigurace, reverse proxy, kontroly a odstavení |
| [Připojení ChatGPT](docs/CHATGPT.cs.md) | OAuth formulář, autorizace, test čtení a zápisu |
| [Přenositelné úložiště a migrace](docs/MIGRACE.cs.md) | Přesun na jiný hosting při zachování domény |
| [Aktualizace přímo z DokuWiki](docs/AKTUALIZACE.cs.md) | Ověřené aktualizace z GitHubu a obnova kódu |
| [Správa příloh](docs/MEDIA.cs.md) | 53 formátů, MIME, ACL, limity, import/export a DSM |
| [Diagnostika a provoz](docs/DIAGNOSTIKA.cs.md) | Chybové stavy, údržba, hlášení problémů |
| [Připravenost v1.0.0](docs/RELEASE_READINESS.cs.md) | Akceptační brány, matice a rizika |

## Přílohy

- Nedestruktivní preflight přesunu a kategorizace blokací referenční kontroly v serverovém logu; ochrany skrytých referencí zachovány.
- Inventář příloh podle namespace a přípon, omezený SHA-256 audit duplicit a viditelných referencí; prázdné reference nejsou důkazem bezpečného smazání.
- Předběžná kontrola cíle a volitelný striktní preflight dávky; kopie a explicitní neatomický přesun/přejmenování stejné přípony, bez přepisu, do 32 MiB dle formátu (bez 3MF), s historií původního ID při smazání.
- Nahrání jednoho souboru nebo dávky 1–3 skutečných příloh do cílů podle ACL a nastaveného režimu příloh; dávka nepřepisuje a není atomická. Po částečném selhání ověřte cíle před opakováním.
- Vložení 1–10 odkazů na existující čitelné přílohy do stránky po načtení její aktuální revize a MD5. Odkaz nemění ACL médií; názvy mohou být viditelné čtenářům stránky.
- Export čitelné přílohy do ChatGPT pomocí pickeru s výslovným souhlasem a ověřením SHA-256, max 4 MiB s nativním guardem a dostatečnou pamětí obou PHP procesů, jinak 1 MiB. Knihovna souborů závisí na podpoře klienta; větší přílohy lze stáhnout nativním ACL odkazem.
- Import PDF, ZIP a vybraných obrázků až 12 MiB pouze při konečném PHP memory_limit a nejméně 192 MiB volné rezervy v každém z obou PHP procesů; jinak 8 MiB. Ostatní formáty 8 MiB, modelové Base64 64 KiB. Jde o původní bufferovanou cestu; nejde o záruku RAM celého hostu. Při rollbacku do v0.5.0 mohou přílohy nad 8 MiB vyžadovat nativní správu médií.
- Přehled uložených přesných cílů podle namespace v administraci bez rozšiřování oprávnění. [Podrobný postup](docs/MEDIA.cs.md).

## Architektura a bezpečnost

- Samostatný plugin mcpoauth využívá původní MCP a knihovnu league/oauth2-server 9.5.0.
- Jeden registrovaný OAuth klient a jeden vybraný neadministrátorský účet. Přesná URL zpětného volání, žádné zástupné znaky ani veřejná dynamická registrace.
- Metadata RFC 8414 a RFC 9728, PKCE S256, jednorázové autorizační kódy, časově omezené tokeny a rotace obnovovacích tokenů s detekcí opakovaného použití.
- Souhlas prostřednictvím existující relace DokuWiki, ochrana CSRF a kontrola identity core_whoAmI. Původní token se nepředává OAuth klientovi; platí ACL DokuWiki.
- Klíče a stav tokenů v neveřejném externím nebo chráněném datovém adresáři, mimo repozitář. HTTPS, kontrola Host a Origin. Provozovatel musí nastavit limity požadavků a omezit citlivé logování na reverse proxy.
- Rozsahy `wiki:read` (stránky, povinný základ), `wiki:write` (zápis stránek), `wiki:media:read` (čtení příloh) a `wiki:media:write` (zápis povolených příloh); výchozí režim pouze pro čtení. Od v0.4.7 je nutný výslovný souhlas s mediálním čtením i při upgradu ze starší verze. `core_getAccessStatus` ukazuje skutečná oprávnění aktuálního tokenu a stav mediálních předpokladů. Discovery zobrazuje konfigurované možnosti, chybějící rozsah při volání vyvolá OAuth výzvu bez provedení operace. Zápis do výslovně povolených stránek nebo celé wiki (`*`) podle ACL, s kontrolou revize a hashe. Blokování prázdných zápisů, administračních nástrojů a přesunu. Výslovné mazání pouze přes `core_deletePage`, samostatnou politiku mazání (přesná ID nebo výslovný režim celé wiki) a rozsah `wiki:delete`. Audit zápisů bez obsahu a tajných údajů.
- Průvodce umožňuje výměnu tajného klíče, odvolání současných tokenů a lokální diagnostiku.

## Ověření a podmínky nasazení

Základ vydání v0.2.8 prošel [CI č. 274](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46684316294) včetně 160 hlášení PASS, skutečného Chromium, migrace úložiště, obnovy tokenů a rollbacku. Dne 1. 12. 2026 bylo na Synology s DokuWiki Mort a PHP 8.4 prakticky ověřeno připojení ChatGPT, vytvoření, čtení, doplnění a úprava testovací stránky, historie tří revizí a odmítnutí nesprávného hashe, zastaralé revize i prázdného zápisu. Tento historický test neprokazuje funkčnost každé novější verze. Aktuální výsledky viz GitHub Actions a changelog.

Každé nové nasazení vyžaduje vlastní kontrolu ACL, HTTPS, ochrany úložiště a kapacity PHP-FPM. Nezávislý bezpečnostní audit zatím neproběhl a obnova tokenů, zakázané ACL a migrace byly samostatně ověřeny v CI, nikoli na produkčním hostingu. Doporučujeme nejprve izolovanou kopii wiki.

## Reference

- [Původní MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp)
- [OAuth knihovna](https://oauth2.thephpleague.com/)
- [Autentizace ChatGPT](https://developers.openai.com/plugins/build/auth)
- [Specifikace MCP autorizace](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)
- [Referenční fork (není bezpečný pro nasazení bez úprav)](https://github.com/NFAcz/dokuwiki-plugin-mcp)

Režim zápisu do celé wiki: povolte omezený zápis a zadejte samotnou `*` do seznamu stránek. Nadále platí ACL účtu MCP. Samotné `*` v seznamu zápisu mazání nepovoluje; správce musí zvlášť povolit přesná ID nebo samotnou `*` také v seznamu mazání. Vyžaduje nový OAuth souhlas a explicitní potvrzení každé stránky. Historie zůstává. Změna odvolá současné OAuth tokeny.

### Režim příloh bez seznamu ID (od v0.5.2)

Správce může výslovně povolit zápis všech podporovaných příloh podle nativní ACL DokuWiki. Po uložení a potvrzení odvolání tokenů znovu autorizujte ChatGPT. Výchozí režim zůstává vypnutý a přesná ID nadále fungují. Režim neobchází ACL, guard, povolené formáty ani ochrany revizí, integrity a referencí. Před rollbackem do 0.5.1 režim vypněte a nastavte přesná ID nebo vypněte import.

### Technické přílohy (od v0.5.3)

Rozšířený katalog a MIME diagnostika: viz [technické přílohy](docs/MEDIA.cs.md) a [příklad místního MIME](docs/mime.technical.conf). Správce vybírá potřebné formáty v DokuWiki, nové formáty pouze ke stažení. Ukládat citlivé zálohy a konfigurace jen do chráněných namespace. Katalog není antivirová kontrola.

### Administrace a Synology DSM (v0.5.6)

Přehledové karty, navigace sekcí, skupiny formátů a filtr. V sekci MIME lze vybrat nepřipravené formáty, zobrazit náhled a potvrdit bezpečný zápis s privátní zálohou (od v0.5.4). Pokud soubor nevyhovuje bezpečnostním kontrolám, v0.5.6 zobrazí konkrétní důvod, režim a UID/GID a nabídne ruční náhled. Na DSM s dědičnými ACL nemění vlastníka ani oprávnění a neobchází automatickou kontrolu. Ruční postup viz [správa příloh](docs/MEDIA.cs.md). Automatická výměna souborů s rozšířenými DSM ACL dosud není ověřena. V této revizi administrace zůstala OAuth oprávnění nezměněna.

Od v0.5.6 ruční náhled funguje i při 0777 hlášeném PHP na DSM; před ruční úpravou ověřte oba SHA-256. Automatická mutace nadále odmítá skupinový i world-write režim. Kategorie jsou sbalené a výchozí filtr zobrazuje chybějící typy.

### Diskový přenos od v0.6.0 (opt-in)

Po aktualizaci je vypnutý. V administraci Nastavení → Import souborů z ChatGPT lze povolit 32/64/128/256/512 MiB pro binární STL, PDF, ZIP, archivy, databázové soubory, PCAP a RouterOS backup. Čas každé fáze 25–180 s. Staging je privátní, s kontrolou SHA-256, diskové rezervy a souběhu; bez Base64 celého velkého souboru mezi PHP procesy. Od v0.6.1 je při aktivovaném diskovém režimu podporován i 3MF s omezenou validací ZIP/XML bez rozbalování na disk. Ostatní formáty, velké ASCII STL, inline a picker export zůstávají na dosavadních limitech. Nejde o garantovaný limit klienta nebo DSM. Před nasazením a zvýšením limitu otestujte hostitele; [podrobnosti a rollback](docs/MEDIA.cs.md).

### Mediální zámek od v0.6.3

Náročná validace streamovaného uploadu/náhrady 3MF probíhá mimo výhradní zámek; nativní zápis zachovává ACL, revizi, MIME a SHA-256. Sdílený zámek čeká přibližně 750 ms, výhradní konverze 1500 ms. Delší souběh může stále vrátit HTTP 503; po nejednoznačném zápisu ověřte stav, neopakujte slepě. Viz [diagnostika](docs/DIAGNOSTIKA.cs.md).

[Monitoring a diagnostika](docs/MONITORING.cs.md)
