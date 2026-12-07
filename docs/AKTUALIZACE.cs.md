# Aktualizace přímo z DokuWiki

**Čeština** | [English](UPDATES.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Migrace](MIGRACE.cs.md)

## První instalace aktualizátoru

Verzi v0.2.3 nebo novější nejprve nainstalujte standardním Správcem rozšíření z ověřeného release ZIP. Starší verze aktualizátor neobsahují. Na Synology ověřte rozšíření Zip (ZipArchive) v PHP-FPM profilu Web Station; bez něj lze nadále používat ruční aktualizace. Pro instalaci a zálohu kódu musí být funkční chráněné úložiště OAuth. PHP musí mít právo zápisu do adresáře conf a adresáře pluginu. Instalace spravovaná Gitem nebo se symbolickými odkazy není podporována.

## Kontrola a instalace

1. V Administrace → MCP OAuth otevřete Aktualizace pluginu a stiskněte Zkontrolovat aktualizace.
2. Zobrazí se nainstalovaná a nejvyšší vhodná nalezená verze z posledních 30 vydání projektu Boym323/dokuwiki-mcp-oauth. Od v0.4.8 se navíc přímo zkontroluje nejvýše jeden následující patch tag od vyšší z nainstalované a nalezené verze. V 1.0.0 automatické vyhledávání vynechává verze s příponou `-rc.N`; RC lze ověřit pouze výslovným výběrem přesné verze a musí být označena jako prerelease. Ostatní předběžná vydání s podporovanou číselnou verzí jsou označena; koncepty se ignorují. Verze se porovnávají semanticky. Pokud seznam neobsahuje požadovanou verzi (např. nová minor verze nebo více chybějících patchů), zadejte přesné číslo vyšší verze bez prefixu v a stiskněte Ověřit konkrétní verzi. Při přechodu z v0.4.8 na v0.5.0 zadejte v případě zastaralého seznamu přímo `0.5.0`. Tato kontrola používá pouze pevný endpoint releases/tags/v{verze} daného projektu. Zdroj výsledku se zobrazí. 404 detailu znamená, že tag nebyl nalezen; odmítnutí API, síťová chyba a neplatná metadata jsou chyby, nikoli důkaz, že žádná aktualizace neexistuje.
3. Pročtěte změny, vytvořte úplnou konzistentní zálohu wiki a zastavte aktivní MCP požadavky. Potvrďte instalaci. Aktualizátor neprovádí automatické aktualizace bez potvrzení.
4. Plugin opět ověří přesný vybraný tag a potvrzená metadata. Není nutné, aby vybraná vyšší verze byla nejvyšší v seznamu. Při změně metadat je nutné nové potvrzení. Stáhne pouze konkrétní release ZIP a odpovídající SHA-256, ověří velikost, hash, strukturu a verzi archivu. Pokud GitHub poskytuje digest assetu, ověří i jeho shodu. Poté vytvoří zálohu kódu a použije nativní instalátor DokuWiki.
5. Po aktualizaci ukončete a znovu spusťte všechny PHP workery obsluhující wiki. Obnovte administrační stránku a ověřte OAuth metadata, čtení, obnovu tokenu a případný omezený zápis. Konfigurace, klíče, databáze OAuth a data wiki nejsou součástí aktualizace.

**Přechod v0.5.0 → v0.5.1:** před nasazením ověřte zátěž PHP-FPM a po restartu skutečné předávání více souborů a export v klientovi ChatGPT. Při návratu na v0.5.0 nejsou data příloh měněna, ale soubory nad 8 MiB mohou vyžadovat nativní správu médií. Konfiguraci ani limit PHP neměňte bez ověření dostupné RAM a souběžnosti workerů.

**Od v0.5.0:** Po instalaci je vyžadována úplná shoda souborů s manifestem ZIP kromě kořenového `manager.dat`. Zbylé soubory mimo balíček mohou vyvolat rollback; správce musí před dalším pokusem mimo provoz zkontrolovat jejich původ a zálohu. Neodstraňujte je naslepo.

SHA-256 ze stejného GitHub vydání chrání před poškozením a záměnou souboru, není to nezávislý digitální podpis. Důvěřujete správci projektu a GitHubu. Preview vydání instalujte nejprve na izolované kopii.

## Pokud starší aktualizátor novou verzi nenajde

Tato oprava je součástí v0.4.8 a novějších; nemění již nainstalovaný kód v0.4.6/v0.4.7. Znovu zkontrolujte seznam vydání. Je-li stále zastaralý a přesný tag dostupný, správce může jednorázově použít ověřený ZIP a stávající transakční metodu Updater::applyPackage v CLI pod skutečným účtem PHP. Předem ověřte kanonické cesty, PHP 8.4 a rozšíření, úplnou zálohu, odstavení všech workerů a MCP provozu, funkční chráněné úložiště, nepřítomnost obou pending markerů a připnutý SHA-256 zveřejněného balíčku. Použijte exkluzivní UpdateLock; nepřepisujte soubory živé wiki ani nespouštějte updater jako root. Pokud kontrola konfigurace nebo úložiště selže, neobcházejte ji. Přechod z vydaných balíčků 0.4.6/0.4.7 je součástí integračních testů. Konkrétní provozní příkazy se musí přizpůsobit hostingu a ověřeným cestám.

## Obnova

Při chybě kopírování nebo neshodě instalovaných souborů se aktualizátor pokusí obnovit a ověřit předchozí kód. Při úspěšném update zůstane dostupná záloha předchozí verze v chráněném adresáři updates uvnitř nastaveného úložiště OAuth. Použijte Obnovit předchozí verzi a potvrďte. Obnovuje se pouze kód pluginu, nikoli SQLite, tokeny, klíče ani wiki data. Před obnovou zastavte MCP provoz. Návrat mezi verzemi s nekompatibilním datovým schématem může vyžadovat samostatný migrační postup; v0.2.3 schéma OAuth nemění.

Aktualizace používá neblokující zámek v conf/mcpoauth-update.lock. MCP a OAuth endpointy při výlučném zámku nebo existenci conf/mcpoauth-update.pending vracejí HTTP 503. Nativní instalace DokuWiki není atomickou výměnou celého adresáře; při pádu PHP, zásahu jiného instalátoru nebo úplném poškození souborů nemusí být administrační rozhraní dostupné.

Pokud obnova v administraci nefunguje:

- Zastavte provoz wiki nebo přístup k pluginu na webovém serveru. Nepokračujte v současné instalaci ani ručním editování souborů.
- V soukromém úložišti najděte updates/previous.json. Odkazuje na složku backup-…/code a manifest. Ověřte hash a integritu zálohy nebo použijte ověřený ZIP předchozí verze z GitHub Releases. Záloha obsahuje kód, nikoli stav tokenů.
- Obnovte pouze adresář lib/plugins/mcpoauth z ověřeného zdroje, zachovejte conf/mcpoauth.path a celé úložiště OAuth. Při obnově z archivu odstraňte zbytky nedokončené instalace pouze z adresáře kódu pluginu.
- Až po kontrole kompletního kódu, oprávnění a ukončení všech aktualizačních procesů odstraňte conf/mcpoauth-update.pending. Soubor zámku nemažte za běhu. Podle prostředí obnovte PHP OPcache. Následně otestujte OAuth a MCP.
- V případě nejistoty nechte provoz odstavený a obnovte ověřenou zálohu kódu. Neobnovujte bez posouzení starou databázi tokenů, protože by se mohly obnovit již odvolané tokeny.

Aktualizátor nepřepisuje serverová pravidla NPM/Web Station. Ochrana datového adresáře a přístup ke GitHubu přes platné TLS zůstávají podmínkou. Nepovolujte PHP-FPM zápis do veřejných adresářů mimo potřebné cesty.

## Přechod v0.5.4 → v0.5.5

Po instalaci restartujte PHP workery a ověřte verzi a core_getAccessStatus. Zkontrolujte novou navigaci a MIME diagnostiku. Na DSM s blokovanou automatickou úpravou použijte [ruční náhled](MEDIA.cs.md). Rollback kódu nevrací MIME mapování ani tokenový stav; konfiguraci obnovujte odděleně z ověřené zálohy. Limity se nemění.

## Přechod v0.5.5 → v0.5.6

Po instalaci restartujte PHP workery. Ověřte ruční náhled na DSM, včetně režimu 0777 hlášeného PHP. Porovnejte oba SHA-256 před ručním zásahem. Automatický zápis při těchto oprávněních zůstává zakázán; rollback kódu nemění MIME konfiguraci ani ACL. Limity beze změny. Viz [správa příloh](MEDIA.cs.md).

## Přechod v0.5.6 → v0.6.0

Diskový režim výchozí vypnutý, po restartu PHP ověřte stav a aktivujte pouze záměrně. Otestujte 32 MiB před vyššími limity. Rollback kódu ani snížení limitu nemaže přílohy, ale velké přílohy mohou vyžadovat nativní správu. [Přenosy a limity](MEDIA.cs.md).

## Přechod v0.6.0 → v0.6.1

Stávající nastavení streamu zůstává. Aktivní režim nově zahrnuje 3MF, s dalšími limity rozbalených dat a XML; vypnutý režim beze změny. Restartujte PHP a ověřte diagnostiku a přenos. Při rollbacku mohou velké 3MF vyžadovat nativní správu. Viz [limity 3MF](MEDIA.cs.md).

## Přechod v0.6.1 → v0.6.2

Mazání stránek zůstává po aktualizaci vypnuto. Stávající OAuth tokeny nezískají nové oprávnění. Pokud potřebujete mazání, prověřte odkazy a historii a v administraci uveďte přesná povolená ID; uložení odvolá tokeny, následuje nový OAuth souhlas. Ověřte `page_delete_configured` a `page_delete_authorized` přes `core_getAccessStatus` a testujte na postradatelné stránce. Před návratem ke starší verzi vypněte mazání a odvolejte tokeny; návrat kódu neobnovuje smazané stránky. Historické revize zůstávají. [Postup](CHATGPT.cs.md).

## Přechod v0.6.2 → v0.6.3

Změna guardu a interního intentu vyžaduje obvyklé odstavení/odtok požadavků a restart PHP workerů. Zachovejte existující inode a ACL mediálního zámku, konfiguraci i data. Ověřte verzi, čekací limity, upload 3MF a webový souběh. Rollback kódu podporován; neměňte lock soubor ani historii příloh. Mazání stránek zůstává opt-in dle v0.6.2.

## Přechod v0.6.3 → v0.6.4

Dosavadní konfigurace i oprávnění zůstávají beze změny. Režim mazání celé wiki zapněte pouze výslovně: nastavte samotnou `*` v seznamu povolených stránek pro zápis a také v samostatném seznamu pro mazání. Změna odvolá tokeny; znovu autorizujte `wiki:delete` společně s `wiki:read` a `wiki:write`. V `core_getAccessStatus` ověřte `page_delete_acl_all`, `page_delete_configured` a `page_delete_authorized`. Nadále platí ACL, konkrétní ID cíle, kontrola revize a MD5, potvrzení a historie. Před rollbackem na v0.6.3 vypněte wildcard mazání nebo jej nahraďte přesnými ID; starší verze tuto konfiguraci nepodporuje. [Postup](CHATGPT.cs.md).


## Přechod v0.6.4 → v0.7.0

Zálohujte kód, data, historii a stav OAuth; ponechte existující lock inode a ACL. Po instalaci odstavte/restartujte PHP workery. Nastavení a scopes se nemění, nové přenosy vyžadují oba mediální scopes a platnou ACL/politiku. Ověřte inventář, audit v testovacím namespace, preflight dávky, kopii a přesun pouze postradatelných nereferencovaných příloh, digest a historii; skutečný export pickerem vyžaduje podporu klienta. Před rollbackem ověřte neúplné operace a oba cíle/zdroje; návrat kódu nevrací soubory ani odkazy. [Správa příloh](MEDIA.cs.md).


## Přechod v0.7.0 → v0.7.1

Zálohujte kód, data a OAuth stav, zachovejte guard a jeho ACL. Po instalaci odstavte/restartujte PHP workery. Oprávnění a konfigurace se nemění. Obnovte katalog nástrojů a ověřte nedestruktivní `core_preflightMediaMove` s čerstvou testovací přílohou a přesnou revizí/SHA-256; při blokaci zkontrolujte administrátorský PHP log (reason=). Neznámá syntaxe zůstává blokována, nejde o automatickou kompatibilitu všech pluginů. Při rollbacku nepřepisujte přílohy ani historii.


## Přechod v0.7.1 → v0.7.2

Ověřená výjimka pro WRAP 2026-06-02 nemění ACL ani nastavení OAuth. Instalujte pouze ověřený ZIP a restartujte PHP workery. Ověřte `core_preflightMediaMove` na čerstvé testovací kopii; případný jiný důvod blokace hledejte v PHP logu. Nesnižujte ochranu a nepoužívejte již dokumentovaný název testovací přílohy. Změněné verze WRAP vyžadují novou revizi.


## Přechod v0.7.2 → v0.7.3

Oprava seznamu historie odstraněného média nemění OAuth ani ACL. Po instalaci ověřte `core_getAccessStatus` (native_deleted_media_history_available) a výpis dříve odstraněného testovacího zdroje, jeho historickou revizi a digest. Není nutná další autorizace.

## Přechod v0.7.3 → v0.8.0

Monitor využívá stávající chráněný state_dir; nevyžaduje migraci OAuth databáze nebo nový souhlas. Před nasazením zálohujte privátní data. Při rollbacku zůstanou monitorovací soubory v state_dir a starší kód je nebude spravovat; případné odstranění musí provést správce. Viz [Monitoring](MONITORING.cs.md).

### Připravovaný přechod mezi hlavními verzemi závislostí

Nativní instalátor DokuWiki přepisuje soubory, ale bez seznamu deleted.files neodstraní staré soubory. Starší aktualizátory správně odmítají odlišný strom souborů. Připravovaný mezikrok ponechává PSR-7 2.x a přidává bezpečné odstranění pouze nadbytečných souborů vendor, jejichž obsah odpovídá ověřené záloze. Při jakékoli jiné odchylce obnoví zálohu. Přímý upgrade na PSR-7 3.x ze starého updateru zatím není podporovaný ani ověřený. Před nasazením mezikroku a následného vydání musí projít migrační testy. Držte provoz odstavený do restartu všech PHP workerů a ověření.

## Přechod v0.8.0 → v0.8.1

Kompatibilní mezikrok zachovává PSR-7 2.13.6 a uzamyká všech 17 produkčních balíčků. Zálohujte kód, konfiguraci, data i privátní OAuth stav. Použijte pouze publikovaný ZIP v0.8.1 s ověřeným SHA-256; pokud není dostupný, neinstalujte kandidáta ani zdrojový ZIP. Aktualizaci provádějte při odstaveném MCP provozu, poté restartujte všechny PHP workery a ověřte verzi, stav OAuth, čtení, oprávnění a diagnostiku. Rollback ověřuje přesný původní strom kódu. PSR-7 3.x není součástí tohoto vydání; před jeho nasazením musí být samostatně ověřena migrace a návrat. Tento mezikrok není nezávislým bezpečnostním auditem ani vydáním v1.0.0.

## Přechod v0.8.1 → v0.8.2 (PSR-7 3.6.0)

Serverový plugin v0.8.1 je povinný kompatibilní mezikrok pro vestavěný updater. Ze starší verze nejprve výslovně vyberte v0.8.1, ověřte zveřejněný ZIP a SHA-256 (857cac0505ce3571dd50a17f55d2d41910c93617332ccd29b8a92f971b0bfe7a), restartujte všechny PHP workery a ověřte provoz. Přímý upgrade ze staršího updateru na v0.8.2 není podporovaný. CI PR #46 potvrdilo odmítnutí přímého upgradu z v0.8.0, přesnou obnovu původních souborů a úspěšný přechod z publikované v0.8.1 na PSR-7 3.6.0, odstranění pěti zastaralých souborů vendor, rollback a opakovaný upgrade. Finální kandidát v0.8.2 podléhá vlastnímu CI. Před instalací zálohujte kód, konfiguraci, wiki data a privátní OAuth stav; použijte výhradně publikovaný ZIP v0.8.2 a jeho SHA-256. Pokud není dostupný, neinstalujte vývojový kandidát. Odstavte provoz, aktualizujte, restartujte všechny PHP workery a ověřte verzi, OAuth, ACL, čtení, přílohy a monitoring. Při chybě využijte ověřený rollback a znovu restartujte PHP. Publikační CI v0.8.2 a základní nedestruktivní produkční akceptace PASS (3. 12. 2026). Plná akceptace přenosů, zátěže, hashů skutečně nainstalovaných souborů a restartu workerů zůstává otevřena. Viz [akceptace](RELEASE_READINESS.cs.md).

## Kandidát v1.0.0-rc.1 (pouze izolované testování)

Stabilní v0.8.2 neakceptuje verze s příponou `-rc.N` ve vestavěném updateru. Kandidát se do produkce nenabízí automaticky. V testovací kopii bez produkčních dat a tokenů ověřte dostupnost výslovně schváleného prerelease ZIP a SHA-256, zastavte provoz a všechny PHP workery, zálohujte kód, conf/data a privátní OAuth stav. Nahraďte celý adresář pluginu ověřeným balíčkem (nikoli overlay; privátní stav musí zůstat mimo něj), ověřte manifest, restartujte a proveďte OAuth, ACL, guard, čtení a mediální akceptaci. Pro návrat zastavte workery a obnovte přesný zálohovaný strom v0.8.2; neobnovujte starý stav tokenů bez samostatného posouzení. Nový updater přijímá přesně `-rc.N` jen při výslovném výběru a správném označení prerelease, automatické vyhledávání RC vynechá. Nezávislý audit a skutečná provozní akceptace ještě nejsou uzavřeny. Používejte pouze testovací prostředí.

## Přechod z v0.8.2 nebo v1.0.0-rc.1 na stabilní v1.0.0

[v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) je veřejné stabilní vydání od 7. 12. 2026. Použijte `mcpoauth-v1.0.0.zip` (923443 B, SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`) a publikovaný checksum. Z v0.8.2 nebo RC1 CI ověřilo opakovanou nativní aktualizaci a přesný rollback s původním instalačním balíčkem. Starší verze musí dodržet výše uvedené migrační mezikroky. Pro RC1 použijte stabilní numerický cíl 1.0.0, nikoli novou předběžnou verzi.

1. Ověřte tag a oba soubory, zálohujte kód, wiki data, konfiguraci a konzistentní privátní OAuth stav.
2. Odstavte provoz, použijte podporovaný updater podle výše uvedeného postupu; nikdy neinstalujte automatický archiv zdrojů ani nepřepisujte živý kód overlayem. Při chybě anonymního GitHub API nepovažujte odmítnutí za nedostupnou aktualizaci; ověřte veřejný release a případně použijte ověřený offline postup.
3. Restartujte PHP workery a ověřte verzi, identitu, scope, ACL, guard, povolené operace a monitoring. Při chybě obnovte přesnou zálohu kódu a zopakujte kontroly; neobnovujte automaticky zastaralý tokenový stav.

Základní živé kontroly 1.0.0 po nasazení správce prošly. Anonymní síťová akceptace updateru, úplná obnova na konkrétním hostu, klientské přenosy a nezávislý audit zůstávají otevřené. Viz [stav akceptace](RELEASE_READINESS.cs.md).
