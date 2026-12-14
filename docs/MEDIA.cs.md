# Správa příloh – v1.0.0

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**Historická ověřená základna je [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), publikované 7. 12. 2026.** Používejte pouze zveřejněný instalační ZIP s ověřeným SHA-256. Nové nasazení nejprve ověřte v izolovaném prostředí; viz [akceptace](RELEASE_READINESS.cs.md).

**Čeština** | [English](MEDIA.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Diagnostika](DIAGNOSTIKA.cs.md) · [Historie vývoje](MEDIA.history.cs.md)

## 1. Oprávnění a nastavení

Přílohy jsou oddělené od zápisu wiki stránek. Nejdříve ověřte neadministrátorský účet MCP a scope wiki:media:read; zápis vyžaduje wiki:media:write, připravený mediální zámek a nastavené cíle. Zámek připravte při vypnutém mediálním zápisu, odstavte a restartujte všechny PHP workery, potvrďte aktivaci. Povolte přesná kanonická ID příloh, nebo explicitní režim všech podporovaných příloh podle ACL. Prázdný seznam při vypnutém ACL režimu zakazuje zápis. Uložení konfigurace odvolá tokeny, nový souhlas je nutný. Nativní ACL AUTH_UPLOAD pro vytvoření a nahrazení, AUTH_DELETE pro mazání, kontrola revize, SHA-256, referencí a guard platí vždy. Není dovoleno neomezené přepisování ani mazání stránek.

## 2. Katalog a MIME

Katalog 53 přípon: PNG/JPG/JPEG/GIF/WebP/PDF; DOCX/XLSX/PPTX/ODT/ODS/ODP/ODG; STL/3MF/STEP/STP/OBJ/GCODE; ZIP/TAR/GZ/TGZ/BZ2/XZ/7Z/RAR/BACKUP; SQLite/SQLite3/DB/PCAP/PCAPNG; TXT/CSV/TSV/JSON/JSONL/CONF/CFG/INI/YAML/YML/TOML/ENV/LOG/MD/SQL/RSC/PROPERTIES/XML/EML/ICS. Složené tar.gz, tar.bz2, tar.xz jsou podporované jako kanonická ID. Vždy platí i nativní MIME konfigurace. Mimo obrázky a PDF vyžadují typy nucené stažení. Viz [příklad mapování](mime.technical.conf).

V administraci otevřete Formáty příloh a MIME konfigurace. Vyhledejte typ, vyfiltrujte nepřipravené, vyberte jednotlivé nebo náhled všech. Na standardním bezpečném conf/mime.local.conf zkontrolujte náhled a potvrďte. Plugin vytvoří soukromou JSON zálohu v state_dir, ověří její bytes a SHA-256, atomicky nahradí soubor a znovu načte nativní mapování. Nezměněné řádky zůstávají, nahrazené mapování je komentované. Zastaralý náhled se odmítne. Změna je globální i pro nativního správce médií, nikoli změna ACL nebo OAuth. Samotný upgrade typy nepovoluje.

### Synology DSM a rozšířená ACL

Pokud jsou MIME soubory skupinově zapisovatelné (např. 0770) nebo mají nestandardní vlastnictví, automatický zápis může být zablokován. Diagnostika uvádí režim, UID/GID a konkrétní důvod; režim souboru není úplnou analýzou DSM ACL. Automatická výměna zachovávající rozšířené DSM ACL nebyla ověřena. Nevypínejte ochranu, neměňte chmod/chown naslepo a nepoužívejte rekurzivní změny oprávnění.

Na DSM byl reprodukován režim 0770 pod root a 0777 pod http pro stejné soubory. Hodnota z PHP sama o sobě neprokazuje zápis pro všechny účty. Od v0.5.6 čistě čtecí ruční náhled připouští obě hodnoty, nikoli však symlink, hardlink, speciální bity, nadlimitní nebo měnící se soubor. Nemá žádnou zápisovou autorizaci. Automatická ochrana zůstává stejná.

1. Zvolte ruční náhled vybraných nebo všech chybějících. Obsahuje pouze potřebná katalogová mapování; nic nezapisuje.
2. Správce serveru zastaví PHP požadavky a další editace. Zkontroluje skutečnou cestu a že cílový soubor je běžný s jedním odkazem; zaznamená stat a na DSM synoacltool -get. Pokud je konfigurace nestandardní, chráněná nebo soubor není běžný, spravuje ji ručně individuálně.
3. Zkontrolujte `sha256sum conf/mime.conf conf/mime.local.conf` proti oběma hashům v náhledu; při nesouladu náhled obnovte. Zálohujte původní bytes mimo webroot, ověřte shodu a SHA-256. Připojte schválené řádky na konec stávajícího mime.local.conf po novém řádku, bez výměny inode a změn vlastníka/ACL. Při chybě obnovte původní bytes ve stejném inode před znovuspuštěním. Neprovádějte současně jiné editace.
4. Porovnejte stat/ACL, restartujte PHP a ověřte core_getAccessStatus: media_format_catalog a media_formats_native_ready. Zopakujte malý skutečný upload a digest. Stav připraveno není zárukou úspěchu každého souboru.

Automatická záloha mime-backup-*.json obsahuje exists, mode, uid, gid, base64, sha256, replacement_sha256 a extensions. Při offline obnově ověřte nový hash, dekódované původní bytes a původní hash. Neobnovujte přes pozdější nezávislé změny; u exists=false odstraňte pouze nově vytvořený soubor. Při nestandardních ACL je nutné individuální obnovení správcem.

## 3. Přenosy a limity

| Operace | Limit |
|---|---|
| Import jednotlivého souboru | 8 MiB; vybrané PNG/JPEG/GIF/WebP, PDF a ZIP až 12 MiB při konečném PHP memory_limit a min. 192 MiB volné rezervy v obou PHP procesech |
| STL a ostatní technické typy v původním režimu | 8 MiB |
| Diskový import vybraných binárních typů | výchozí vypnuto, volitelně 32/64/128/256/512 MiB |
| Dávka core_uploadMediaFiles | 1–3 soubory, jednotlivý limit dle formátu/režimu, neatomická |
| Inline Base64 | 64 KiB |
| Picker export | 1 MiB, až 4 MiB s guardem a dostatečnou pamětí obou procesů |
| Stažení z HTTPS | connect 5 s, transfer 25 s |

Původní paměťová cesta není streamování ani garance RAM hostu. Před opakováním částečně neúspěšné dávky načtěte skutečné cíle. Export do ChatGPT vyžaduje uživatelský souhlas a podporu klienta; větší přílohy stahujte nativním ACL odkazem. Import ze schválených přesných HTTPS domén nebo explicitně z veřejných HTTPS zdrojů kontroluje veřejnou IPv4, TLS, zakazuje proxy a redirecty. Veřejný režim vyžaduje nezávislou egress ochranu; nevkládejte signed URL do dokumentace.

### Diskový import (v0.6.0)

V nastavení zvolte limit 32, 64, 128, 256 nebo 512 MiB a časový limit 25–180 s pro každou z fází (stahování a nativní uložení; celkový čas může být delší). Hodnota 0 = původní režim. Uložení konfigurace odvolává tokeny stejně jako dříve. Podporované vyšší limity: binární STL, 3MF, PDF, ZIP, TAR/GZ/TGZ/BZ2/XZ/7Z/RAR, SQLite/SQLite3/DB, PCAP/PCAPNG a RouterOS BACKUP. ASCII STL nad 8 MiB, obrázky, Office a textové formáty zůstávají na původních limitech; nativní MIME musí vyhovovat, zejména nucené stažení. Obsahové kontroly binárních souborů jsou kontrolou typu/hlaviček, nikoli antivirem nebo zárukou obnovitelnosti zálohy.

Každý přenos z autorizované HTTPS URL zachovává kontrolu originu, připnutí veřejné IPv4, TLS a zákaz redirectů. Bytes se ukládají do soukromého souboru s náhodným nonce, hash se počítá po blocích. Nativní jednorázový intent neobsahuje velký Base64 ani URL, pouze očekávanou velikost/hash a cílové ID. Nativní proces znovu ověří hash, identitu, ACL, guard, revizi a typ a uloží pomocí media_save na stejném filesystemu; neexistující cíl nepřepíše. Velký restore kopíruje historickou revizi po blocích. Předem vyžaduje volné místo na stagingu (limit + 64 MiB), během stahování opakovaně kontroluje rezervu a před archivací velké revize kontroluje volné místo v mediaolddir. Jde o konzervativní kontrolu, ne rezervaci disku nebo kvótu hostitele. Jedna streamovaná proxy operace současně přes privátní lock, nativní mutace stále pod společným výhradním guardem. Nedokončený incoming se odstraní při běžné chybě; osiřelý incoming po 15 minutách při dalším streamu, nativní stage při další nativní streamované mutaci pod výhradním guardem. Neodstraňujte zámky ručně za provozu. Při nejednoznačném timeoutu nejprve ověřte skutečný cíl a digest, neopakujte slepě.

Ověřte core_getAccessStatus: stream_upload_max_bytes, stream_upload_formats, stream_timeout_seconds. 128 MiB je ověřená cílová hodnota v izolovaném TLS testu (CI 47080332904, před finálním verzováním), 512 MiB je konfigurační strop, ne potvrzená kapacita klienta, DSM, reverse proxy ani PHP-FPM. Doporučený začátek na skutečném hostu 32 MiB, poté měřit 64 a 128 MiB. Sledujte peak RSS obou PHP workerů, dobu, volný disk, logy a historické revize. Export pickerem 1–4 MiB podle guardu a paměti, přímá Base64 64 KiB, počet souborů 1–3. Před rollbackem nebo snížením limitu evidujte velké přílohy; soubory zůstávají, ale starší MCP nemusí umět jejich digest/nahrazení/obnovu/smazání. Použijte nativní správu s ACL, nemažte data.

## 4. Nástroje a akceptační test

- core_getAccessStatus a core_whoAmI: konfigurace, udělené scopes, identita.
- core_listMedia, core_searchMedia, core_getMediaInfo, core_getMediaHistory, core_getMediaUsage, core_getMedia, core_getMediaDigest a core_getMediaDownloadLink: čtení a metadata pod ACL.
- core_uploadMedia/core_uploadMediaFile/core_uploadMediaFiles: nový cíl, nikdy nepřepisuje. core_replaceMedia/core_replaceMediaFile, core_deleteMedia a core_restoreMedia vyžadují revizi/hash a nativní oprávnění.
- core_openMediaPicker a pomocné nástroje core_pickerProbeMediaFile, core_pickerUploadMediaFile, core_pickerReplaceMediaFile, core_pickerExportMedia: interakce klienta; core_probeMediaFile a core_inspectMediaFile pro diagnostiku tvaru vstupu.
- core_appendMediaLinks: 1–10 odkazů na existující čitelné přílohy s očekávanou revizí a MD5 stránky. Vyžaduje wiki:read, wiki:write a wiki:media:read. Odkazy nemění ACL.

Ověřte malý syntetický soubor v testovacím namespace, digest, odmítnutí zakázaného cíle a stale revize; teprve poté skutečnou přílohu z ChatGPT. Obsahové kontroly nejsou antivirové: text UTF-8, JSON/XML syntax (bez DTD), ZIP metadata Office/3MF bez známých maker a aktivních komponent, binární hlavičky archivů/SQLite/PCAP/RouterOS backup. Zálohy nejsou ověřené jako obnovitelné. Citlivé soubory ukládejte do chráněných namespace, ideálně šifrované. Nepovolujte HTML, SVG, spustitelné soubory ani Office s makry.

## 5. Aktualizace a rollback

Při rollbacku do v0.5.4 zůstává MIME soubor a jeho změny; návrat kódu není návratem konfigurace. Restartujte PHP a ověřte stav. Před rollbackem do v0.5.2 odstraňte nové přípony z přesného seznamu ID, nikoli data; před v0.5.1 vypněte ACL-wide režim nebo nastavte přesná ID. Starší verze mohou mít nižší velikostní limity. [Aktualizace](AKTUALIZACE.cs.md).

### Velké 3MF od v0.6.1

Při aktivním diskovém režimu platí nastavený limit komprimované přílohy také pro 3MF. Originální soubor zůstává identický včetně konfigurace sliceru. Před otevřením ZIP: nejvýše 4096 položek, centrální adresář do 8 MiB, obyčejný jednodiskový ZIP (bez ZIP64 adresáře), STORE/DEFLATE, bez šifrování, nebezpečných cest, duplicit bez ohledu na velikost písmen, odkazů a známých aktivních částí. Po rozbalení maximálně 512 MiB na model, 768 MiB souhrn, 32 MiB ostatní položka, 256 KiB pro povinná OPC metadata; poměr nejvýše 200:1 s výjimkou položek do 1 MiB. Skutečná velikost a CRC se čtou po blocích. Model 3D/3dmodel.model, typ a kořenový vztah jsou povinné. XMLReader čte UTF-8 XML/model/rels přímo ze ZIP streamu, bez DTD, entit, externích vztahů, bez extrakce, DOM a LIBXML_PARSEHUGE; max 30 milionů uzlů celkem, hloubka 128, 64 atributů na uzel, časová rezerva 10 s z nativního timeoutu. Kontrola není úplná validace geometrie ani 3MF specifikace; některé jiné varianty balíčku mohou být odmítnuty. Bez aktivovaného streamu platí stará kontrola a limit 8 MiB. Při rollbacku do 0.6.0 mohou velké 3MF vyžadovat nativní správu. Produkční akceptace vyžaduje reálný 3MF přes ChatGPT, shodný SHA-256 a měření času/RSS na DSM.

### Kratší výhradní zamčení od v0.6.3

Streamovaný upload a náhrada 3MF validují ZIP/XML v privátní fázi proxy před nativním voláním, bez držení výhradního zámku wiki. Jednorázový intent nese interní důkaz validace vázaný na přesnou velikost, SHA-256 a MIME. Nativní proces znovu ověří hash před a po převzetí stage, aktuální MIME, identitu, ACL, revizi a zápis. Důkaz není klientský parametr. Restore, digest, delete a ostatní formáty zachovávají původní rozsah zamčení. Celkový čas klientské operace může zahrnovat stahování, validaci a nativní zápis, nikoli jediný timeout. Sdílený zámek čeká asi 750 ms, výhradní konverze 1500 ms, při neúspěšné konverzi se obnoví sdílený zámek nebo požadavek skončí 503. Dlouhý souběh stále může vést k 503. Automaticky se opakuje pouze získání zámku, ne zápis. Ověřte cíl a digest po nejednoznačném výsledku. Zámek nikdy nemažte ani neměňte jeho inode za provozu.


### Od v0.7.0 – čtecí inventář 

`core_getMediaInventory` agreguje pouze aktuální metadata z nativního ACL-filtrovaného `core_listMedia`. Vyžaduje `wiki:read` a `wiki:media:read`, namespace a hloubku 1–3. Vrací počty a bajty za přesný namespace a poslední příponu; kořen má prázdný namespace. Nejvýše 10 000 položek a 200 skupin v každé dimenzi, při překročení zúžit dotaz. Nejde o úplný filesystemový inventář, historii, detekci duplicit ani důkaz pro smazání. Žádné čtení obsahu, další síťové požadavky ani mutace. Změny mezi voláními jsou možné.


`core_auditMedia` (od v0.7.0) přijímá 1–3 výslovně zvolené ID a režim `duplicates` nebo `references`. Duplicity porovnává podle SHA-256 a velikosti ověřené revize; max. 32 MiB na soubor, 64 MiB na výzvu, nativní limit platí také. Reference jsou pouze počty viditelných indexovaných odkazů po nativní kontrole ACL a existence. Prázdný výsledek není důkaz osiřelosti. Výsledky mohou být dílčí, při busy se zastaví. Časový rozpočet 12 s pro zahájení další položky není tvrdý timeout již spuštěného RPC. Žádné automatické mazání. V0.7.0 zvyšuje limit `core_appendMediaLinks` na 10; upload zůstává 1–3 soubory.


### Od v0.7.0 – bezpečné přenosy a předběžná kontrola

`core_preflightMediaUpload` ověřuje cílovou politiku, nativní ACL, nepřítomnost cíle a MIME mapování bez stažení či zápisu přílohy. `core_uploadMediaFiles` volitelně přijímá `strict_preflight=true`, kdy všechny cíle projdou touto kontrolou ještě před prvním stažením; nejsou rezervovány a následné jednotlivé kontroly zůstávají povinné. Dávka je stále neatomická, 1–3 soubory.

`core_copyMedia` a `core_moveMedia` vyžadují oba mediální scopes, konkrétní `source_media`, `source_revision`, `source_sha256` a nový cílový `media` stejné přípony. Přenos nejvýše 32 MiB a skutečný limit formátu, 3MF není v těchto operacích povoleno (velké soubory využívají stávající upload). Kopie může mít jiné ACL cíle, nepřenáší historii a zdroj nemění. Přesun/přejmenování navíc vyžaduje `confirm=true`, povolení obou ID, nativní ACL DELETE zdroje, historii a úplné stávající kontroly referencí včetně skrytých stránek. Neaktualizuje odkazy. Nejprve ověřená kopie bez přepsání, poté samostatná kontrolovaná delece zdroje s historií. Pokud druhá část selže, potvrzený cíl zůstává a výsledek je neúplný; znovu načíst obě ID, žádný automatický replay. Nejde o atomický přesun nebo bezpečné vymazání tajemství.


### Od v0.7.0 – větší privátní export

Picker může s dostupným nativním zámkem a konečným PHP memory_limit s rezervou alespoň 96 MiB v obou procesech exportovat nejvýše 4 MiB. Nativní čtení omezuje skutečné bajty před Base64 a ověřuje revizi/SHA-256 a ACL; pouze privátní `_meta` komponenty, žádná veřejná URL ani bajty v textu odpovědi. Bez zámku původní 1 MiB režim, při nedostatečném rozpočtu nativního procesu může být efektivní limit nižší než diagnostický údaj proxy. Pro větší soubory nativní přihlášený odkaz. Uložení do ChatGPT závisí na podpoře klienta a vyžaduje explicitní potvrzení; skutečný klient nebyl ověřen.


### Diagnostika přesunu – v0.7.1

`core_preflightMediaMove` používá stejné cílové ID, zdroj, revizi a SHA-256 jako přesun (bez `confirm`). Pod nativním guardem ověří oprávnění DELETE zdroje, politiku obou ID, nepřítomnost cíle, MIME mapování, zdrojovou revizi/digest, nastavení historie a úplnou konzervativní kontrolu referencí. Neprovádí validaci obsahu ani přesun, nevytváří rezervaci cíle. Přesun všechny kontroly opakuje. V PHP logu hledejte `mcpoauth: media reference scan blocked reason=`; např. `unreviewed_plugin` (volitelně bezpečný identifikátor syntaxe), `dynamic_html_php`, `deadline`, `page_size_limit`, `page_count_limit`, `total_size_limit`, `symlink`, `page_path_mismatch`, `page_read_failed`, `scan_exception`, `literal_name_match`, `indexed_reference`, `parsed_reference`. Kód MCP zůstává obecný; log nezahrnuje názvy skrytých stránek, cesty, obsah ani výjimkové zprávy. Nepovolujte neznámou syntaxi bez revize. Doslovný název souboru v dokumentaci je nadále konzervativní blokace i bez indexovaného odkazu; testujte s čerstvým ID, které ještě není zapsáno na wiki.


### Kompatibilita WRAP – v0.7.2

**Škálování kontroly referencí (#80, nevydáno).** Úplný konzervativní sken používá nejvýše 5 000 stránek, 1 MiB na stránku, 32 MiB souhrnně a monotónní rozpočet 10 s. Při překročení limitu se destruktivní operace odmítne, nikoli povolí podle neúplného indexu. Izolovaný benchmark přidává 100, 500 a 5 001 skrytých syntetických stránek, nadměrnou stránku a následnou obnovu; výsledky platí pouze pro daný fixture. Posouzené alternativy: přesný cache klíč obsahu + verze parseru/pluginů by mohl ušetřit parsování, ale musí být ověřena úplnost všech souborů, invalidace ACL a dynamické syntaxe i souběh editací. Asynchronní index či samotný mtime bez úplné validace nejsou dostatečnou autoritou. Do schválení spolehlivého modelu zůstává plný sken; větší wiki používá nativní správu po individuální kontrole referencí a odstavení souběžných editací. Nejde o atomický snapshot všech editací wiki.

Ověřená strukturální syntaxe WRAP 2026-06-02 ([upstream commit](https://github.com/selfthinker/dokuwiki_plugin_wrap/commit/fa67e7a80de989acd188fa6e714eba9b92d74a2b)) nepřerušuje referenční kontrolu. Povolené jsou pouze přesné tvary instrukcí div, block, WRAP, span, inline, wrap a interní closesection. Při prvním výskytu v každém skenu se kontroluje přesná velikost a SHA-256 12 zdrojových souborů, nikoli pouze datum verze. Obsah obalu parser vydává samostatně, proto všechny vnořené odkazy a neznámé pluginy zůstávají kontrolovány. Odlišný či změněný WRAP zůstane blokovaný; po aktualizaci pluginu je nutná nová revize a po instalaci restart PHP workerů. Kontrola se týká referencí ve zdrojích wiki stránek, nikoli libovolných odkazů generovaných externími CSS/JS, šablonami nebo styly exportu ODT. Žádné automatické povolení pluginů podle prefixu.


### Historie po smazání nebo přesunu (v0.7.3)

`core_getMediaHistory` při chybě nativní historie použije chráněnou alternativu pro ID bez aktuálního souboru. Vyžaduje `wiki:media:read`, nativní ACL READ a připravený guard, ověřuje cestu changelogu a archivu, vrací pouze dostupné archivované revize a `id`, `revision`, `type`, `sizechange`. Offset `first` počítá řádky changelogu (včetně vynechaných záznamů smazání), nejvýše 10000; changelog max. 2 MiB, `recent` 1–1000. Neprovádí syntézu nebo zápis historie. U aktuálního souboru zůstává původní nativní chování.

Na hostech, kde libmagic neumí odlišit validní PCAPNG od obecného binárního obsahu, může pro skutečný obsah vrátit `application/octet-stream`. Pokud je přípona PCAPNG explicitně mapována na `!application/x-pcapng`, validátor přijímá tento obecný výsledek pouze společně s PCAPNG magic a endian markerem.

## Provozní upřesnění verze 1.0.0

Verze 1.0.0: kolize čtecích mediálních nástrojů vracejí HTTP 503, Retry-After: 5 a media_guard_busy; bezpečné čtení lze opakovat po uvolnění. Zápisy při nejednoznačném výsledku neopakujte bez ověření. CLI údržbu (např. bin/indexer.php) spouštějte pod skutečným účtem PHP-FPM, nikoli jiným UID; neplatný/obsazený guard končí na STDERR s kódem 1. Zámky nikdy neodstraňujte ani neměňte za provozu. Chyba media_filesystem_mismatch znamená, že staging state_dir a cílový adresář médií neleží na stejném souborovém systému nebo stav nelze ověřit. Přesuňte úložiště schválenou offline migrací; žádný neatomický fallback. U přenositelného úložiště zajistěte statickou blokaci data na webserveru, kapacitu pro vnořené požadavky a měřte souběh na cílovém hostu. Preferujte soukromý externí state_dir mimo všechny webrooty a aliasy, na stejném filesystemu; runtime HTTPS ochranu nevypínejte.
