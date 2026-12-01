# Aktualizace přímo z DokuWiki (v0.2.3)

**Čeština** | [English](UPDATES.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Migrace](MIGRACE.cs.md)

## První instalace aktualizátoru

Verzi v0.2.3 nebo novější nejprve nainstalujte standardním Správcem rozšíření z ověřeného release ZIP. Starší verze aktualizátor neobsahují. Na Synology ověřte rozšíření Zip (ZipArchive) v PHP-FPM profilu Web Station; bez něj lze nadále používat ruční aktualizace. Pro instalaci a zálohu kódu musí být funkční chráněné úložiště OAuth. PHP musí mít právo zápisu do adresáře conf a adresáře pluginu. Instalace spravovaná Gitem nebo se symbolickými odkazy není podporována.

## Kontrola a instalace

1. V Administrace → MCP OAuth otevřete Aktualizace pluginu a stiskněte Zkontrolovat aktualizace.
2. Zobrazí se nainstalovaná a nejvyšší vhodná verze z posledních 30 vydání projektu Boym323/dokuwiki-mcp-oauth. Předběžná vydání jsou zahrnuta a označena, koncepty se ignorují. Verze se porovnávají semanticky, nikoli podle data.
3. Pročtěte změny, vytvořte úplnou konzistentní zálohu wiki a zastavte aktivní MCP požadavky. Potvrďte instalaci. Aktualizátor neprovádí automatické aktualizace bez potvrzení.
4. Plugin opět ověří vybranou verzi, stáhne pouze konkrétní release ZIP a odpovídající SHA-256, ověří velikost, hash, strukturu a verzi archivu. Pokud GitHub poskytuje digest assetu, ověří i jeho shodu. Poté vytvoří zálohu kódu a použije nativní instalátor DokuWiki.
5. Obnovte administrační stránku a ověřte OAuth metadata, čtení, obnovu tokenu a případný omezený zápis. Konfigurace, klíče, databáze OAuth a data wiki nejsou součástí aktualizace.

SHA-256 ze stejného GitHub vydání chrání před poškozením a záměnou souboru, není to nezávislý digitální podpis. Důvěřujete správci projektu a GitHubu. Preview vydání instalujte nejprve na izolované kopii.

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
