# Přenositelné úložiště a migrace DokuWiki

**Čeština** | [English](MIGRATION.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Instalace](INSTALACE.cs.md)

## 1. Přenositelné úložiště (v0.2.1)

V průvodci Administrace → MCP OAuth je výchozí hodnota úložiště `@data/mcpoauth`. Odkazuje na nakonfigurovaný datový adresář DokuWiki, standardně `data/mcpoauth`. Ukazatel v `conf/mcpoauth.path` obsahuje `@data/mcpoauth/local.php` a vlastní konfigurace používá relativní značku, nikoli absolutní cestu konkrétního hostitele.

Například na Synology může být skutečné umístění `/volume1/web/dokuwiki.boym.cz/data/mcpoauth`, po přesunu do LXC například `/var/www/dokuwiki/data/mcpoauth`. Tyto cesty jsou pouze příklady; ověřte skutečnou konfiguraci.

Externí absolutní adresář z v0.2.0 zůstává podporovaný a je bezpečnější volbou, pokud nelze garantovat ochranu datové složky. Existující konfigurace se automaticky nepřesouvá. Vlastní datový adresář je podporován mimo webové kořeny; nestandardní datová cesta uvnitř webového kořene se odmítne.

## 2. Zabezpečení před instalací

Datový adresář nesmí být dostupný přes žádný webový alias, HTTP port, alternativní doménu, přímý přístup k backendu ani vykonávání PHP skriptů. Nejdříve nastavte ochranu webového serveru, potom instalujte a generujte klíče. Samotné .htaccess nestačí na Nginxu. Chráněny musí být i ostatní neveřejné složky DokuWiki.

Příklad pro Nginx, pokud je wiki v kořeni vlastní domény, v kontextu server:

```nginx
location = /data { return 403; }
location ^~ /data/ { return 403; }
```

U wiki v podadresáři doplňte příslušný prefix. Pro Apache nastavte zákaz přístupu k celému skutečnému datovému adresáři, například Require all denied v odpovídajícím Directory bloku. Ověřte konfiguraci a všechny přístupové cesty. Na Synology může být potřeba ochrana v Nginx Proxy Manageru i na backendu Web Station. Nevystavujte nechráněný backend.

Při vytváření přenositelného úložiště plugin nejprve vytvoří netajné testovací soubory s různými příponami a kontroluje přes HTTPS, že požadavky skončí 403 nebo 404. Samostatný pozitivní test potvrdí, že požadavek dorazil do stejné instalace. Teprve poté generuje klíče. Při běžných požadavcích ověřuje nedostupnost netajného kontrolního souboru; při chybě zastaví OAuth/MCP zpracování.

**Tyto kontroly nejsou důkazem ochrany všech aliasů nebo všech možných cest.** Pokud správce odstraní ochranu webového serveru, statický server může soubory zpřístupnit bez spuštění pluginu. Proto musí být ochrana nastavena před kopírováním jakýchkoliv tajných dat na nový host. Při podezření na únik zastavte provoz a rotujte všechny dotčené klíče a tokeny.

## 3. Přesun na nový hosting při zachování domény

1. Připravte cílové PHP 8.4, DokuWiki, původní MCP a mcpoauth. Zajistěte potřebná rozšíření, dostatečnou kapacitu FPM, HTTPS, veřejnou doménu, přepisy OAuth well-known a dostupnost veřejné URL ze serveru.
2. **Před kopírováním tajných souborů** ověřte zákaz přístupu ke složce data ze všech cest. Použijte pouze netajné testovací soubory v nové instalaci; ověřte přímý backend i proxy a přístup bez přihlášení. Nestačí ověřit starý server přes stále platné DNS.
3. Zastavte zápisy a všechny OAuth/MCP požadavky na zdroji. Vytvořte konzistentní zálohu celé wiki, včetně `conf`, `data`, metadat DokuWiki a `data/mcpoauth` s klíči, konfigurací a SQLite databází. Při kopírování nesmí probíhat zápis do databáze. Záloha obsahuje tajné údaje.
4. Obnovte wiki na nové cestě. Zajistěte vlastníka PHP-FPM a režim 0700 pro soukromou složku a 0600 pro soubory. Zachovejte uživatele, ACL, nastavení Remote API, nativní token a jeho metadatové úložiště včetně `_htcookiesalt2`. Případné jiné absolutní cesty v konfiguraci DokuWiki přizpůsobte novému hostingu. Neměňte relativní značky pluginu.
5. Přesměrujte doménu na nový host. Zachovejte přesnou veřejnou základní URL (včetně případného podadresáře), issuer, resource, callback a OAuth klienta. Původní instanci neprovozujte souběžně s kopií stejného tokenového stavu.
6. Ověřte metadata, HTTP 401 bez tokenu, identitu MCP účtu, čtení, obnovu existujícího OAuth tokenu a revizně kontrolovaný zápis do testovací stránky, pokud byl povolen.

Při zachování URL, klíčů, databáze, konfigurace a nativního tokenu není změna cesty důvodem k nové autorizaci. Vypršení tokenů, změna domény/podadresáře, ztráta dat nebo změna bezpečnostního nastavení může vyžadovat nové připojení. Neobnovujte starou tokenovou databázi do běžící instalace bez posouzení rizika obnovení odvolaných tokenů.

## 4. Aktualizace a návrat

Při upgradu v0.2.0 → v0.2.1 se existující externí konfigurace zachová. Pokud již máte funkční externí nastavení, přenos do datové složky není automatický; ponechte ho externě nebo použijte novou instalaci po bezpečném odstavení a revokaci. Nepřepisujte stávající klíče. Pro návrat na v0.2.0 je přenositelné nastavení nepodporované; použijte bezpečnou zálohu před upgradem nebo externí konfiguraci. Obnovu starých tokenů nepovažujte za bezpečnou revokaci.

## Mediální zámek a MIME

Při odstavené konzistentní migraci zachovejte conf/mcpoauth-media.lock a případný marker, conf/mime.local.conf, conf a data včetně historie příloh, indexů a privátních mime-backup-*.json. Nepřenášejte neověřenou rozpracovanou aktivaci; dokončete ji podle návodu a ověřte guard po restartu. Na novém hostu znovu zkontrolujte ACL, vlastníky a nativní MIME. [Správa příloh](MEDIA.cs.md).
