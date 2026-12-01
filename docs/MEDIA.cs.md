# Správa příloh – návrh v0.4.0
Stav: rozpracovaný návrh, první iterace metadat. Nevydáno, nenasazeno.

## První iterace
Pouze core_listMedia (namespace, depth 1–3) a core_getMediaInfo (media, rev, hash).
Používá původní MCP pod ověřenou neadministrátorskou identitou a wiki:read. Nativní nástroje musí být skutečně dostupné. Proxy zveřejní nové nástroje jen při přesné verzi Release 2026-07-14c "Mort". Ověřený zdroj: https://github.com/dokuwiki/dokuwiki/blob/release-2026-07-14c/inc/Remote/ApiCore.php (mediaAclPath). Verze sama není důkaz integrity lokálního kódu. Před nasazením nutné integrační testy ACL v izolované wiki (zejména kolize ID stránky a média, odepřený namespace, vnořené namespace, přímé volání bez tools/list). Omezené ASCII kanonické ID, bez regexu, wildcard a průchodu cestou. Výpis nativně obsahuje jen dostupné přílohy; ověřit v testu. Volitelný nativní MD5 je metadata, nikoli SHA-256.

## Další iterace (zatím neimplementováno)
- Binární čtení: ověřit bezpečné rozhraní klienta ChatGPT, limit velikosti, SHA-256, autorizaci každého přenosu a absenci binárních dat a tokenů v debug logu původního MCP. Stávající limit vstupu 2 MiB a upstream odpovědi 16 MiB nelze zaměnit za limit souboru. Base64 přidává přibližně třetinu.
- Nahrání: samostatné výslovné povolení mediálního zápisu, oddělené od write_pages a wiki-wide režimu, ACL namespace AUTH_UPLOAD, seznam přípon, validace MIME a obsahu, velikost, striktní Base64, SHA-256. Nový soubor nesmí přepsat existující.
- Náhrada a mazání: ověřit nativní atomicitu vůči webovému rozhraní, očekávanou revizi/hash, referenční kontrolu nezávislou na viditelnosti odkazujících stránek, AUTH_DELETE, audit bez obsahu. Při neřešitelném závodu nebo neúplných referencích operaci nepovolit. Žádné automatické povolení existujícími tokeny.
- Historie a obnova: nativní mediální revize, ověřit filtraci citlivých metadat a viditelnost odkazujících stránek, obnovu řešit jako bezpečnou náhradu.
- Testy: regresní sada OAuth a stránek, nativní integrace, chybné ACL, neexistující a neplatné ID, výpadek upstreamu, souběh, velké soubory, MIME, logy, klientský roundtrip s SHA-256.

Všechny binární a zapisovací nástroje zůstávají v této iteraci zakázané. Před stabilním vydáním ověřit reálný přenos přílohy z ChatGPT a zpět, migraci, aktualizaci a rollback. Žádné nasazení z této větve bez kontroly.
