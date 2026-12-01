# Správa příloh – návrh v0.4.0
Stav: rozpracovaný vývoj, nevydáno, nenasazeno. Stabilní produkce v0.3.0 beze změny.

## Implementovaná čtecí iterace
- core_listMedia (namespace, depth 1–3), core_getMediaInfo (media, rev, hash), core_getMediaHistory (media, first 0–10000) a core_getMediaUsage (media).
- core_getMedia vrací JSON s ID, revizí, velikostí, SHA-256, encoding=base64 a data. Limit 64 KiB původních dat, nativní metadata před/po čtení, kontrola dekódování, velikosti a MD5 nativní revize. SHA-256 ověřuje přenesené bajty, není nativním precondition pro zápis. Nejde o přímý soubor ke stažení v ChatGPT; klientský roundtrip dosud neověřen. Nativní API může alokovat obsah před kontrolou odpovědi při souběžné změně; zátěžové testy jsou podmínkou nasazení.
- Binární čtení je skryté a odmítnuté při aktivním nativním debug logu (Logger::isLogging); nativní MCP zapisuje celá těla požadavků a odpovědí do debug logu. Ověřit i konfiguraci reverse proxy, PHP a backendu; tento guard nenahrazuje audit logů. Upstream musí být stejná instalace wiki podle pevné konfigurace.
- Historie záměrně nevrací IP, autora a souhrn, pouze ID, revizi, typ a změnu velikosti. Reference respektují ACL odkazujících stránek a index; prázdný výsledek není důkaz bezpečnosti mazání.
- Původní MCP pod ověřenou neadministrátorskou identitou a wiki:read. Nativní nástroje musí být dostupné. Proxy zveřejní nové nástroje jen při přesné verzi Release 2026-07-14c "Mort". Ověřený zdroj: https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14c/inc/Remote/ApiCore.php (mediaAclPath). Verze sama není důkaz integrity lokálního kódu. Omezené ASCII kanonické ID, bez regexu, wildcard a průchodu cestou. Výpis nativně obsahuje jen dostupné přílohy; ověřuje integrační test.
- Přidány testy nativní ACL včetně kolize ID stránky a média, binární bajty PNG, velikostní limit, historii skutečných revizí, odmítnutí zakázaného namespace, blokaci debug logu, regresní zákaz zápisu. Výsledky posledního běhu nutno ověřit.

- CI 46709758864: 192 hlášení PASS včetně skutečných PNG revizí, limitu, ACL a debug režimu. Nově přidáno core_searchMedia: doslovná ASCII část ID, hloubka 1–3, limit 1–100, offset 0–10000; filtrování nativního výpisu s ACL, žádné uživatelské regulární výrazy. Integrační test vyhledávání přidán, nový výsledek zatím neověřen.

## Zbývající implementace
- Přímé klientské předání souboru namísto textové Base64; ověřit podporu ChatGPT. Stávající limit vstupu 2 MiB a upstream odpovědi 16 MiB nelze zaměnit za limit souboru. Base64 přidává přibližně třetinu.
- Nahrání: samostatné výslovné povolení mediálního zápisu, oddělené od write_pages a wiki-wide režimu, ACL namespace AUTH_UPLOAD, seznam přípon, validace MIME a obsahu, velikost, striktní Base64, SHA-256. Nový soubor nesmí přepsat existující.
- Blokující zjištění ze zdroje Mort c: media_save kontroluje existenci souboru před MEDIA_UPLOAD_FINISH a následným rename/copy; samotné overwrite=false není atomická záruka proti souběžnému vytvoření. media_delete kontroluje odkazy před MEDIA_DELETE_FILE a unlink; podmínku může narušit souběžný zápis a index. Mutex pouze v OAuth proxy nechrání před nativním webovým UI ani přímým API. Zdroj https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14c/inc/media.php. Před zpřístupněním mutací navrhnout společnou transakční/uzamykací vrstvu respektovanou všemi relevantními cestami zápisu, přezkoumat závody a skutečnou konzistenci indexu. Nepřidávat nechráněné saveMedia/deleteMedia do allowlistu.
- Náhrada a mazání: očekávaná revize/hash, referenční kontrola nezávislá na viditelnosti odkazujících stránek, AUTH_DELETE, audit bez obsahu. Obnovu řešit jako bezpečnou náhradu dostupné historické revize. Žádné automatické povolení existujícími tokeny.
- Testy: regresní sada OAuth a stránek, nativní integrace, chybné ACL, neexistující a neplatné ID, výpadek upstreamu, souběh, velké soubory, MIME, logy, klientský roundtrip s SHA-256.

Všechny mediální mutace zůstávají zakázané. Před stabilním vydáním ověřit reálný přenos přílohy z ChatGPT a zpět, migraci, aktualizaci a rollback. Žádné nasazení z této větve bez kontroly.
