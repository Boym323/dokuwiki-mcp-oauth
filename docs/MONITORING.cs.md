
[1m[33mDebian LXC Container[m
  🌐  [m[33mProvided by: [1;92mcommunity-scripts ORG [33m| GitHub: [1;92mhttps://github.com/community-scripts/ProxmoxVE[m

  🖥️  [m[33mOS: [1;92mDebian GNU/Linux - Version: 13[m
  🏠  [m[33mHostname: [1;92mzl-sklik-mcp[m
  💡  [m[33mIP Address: [1;92m192.168.0.109[m

# Monitoring MCP

Přehled v administraci MCP OAuth → Diagnostika, nejvýše 7 UTC dnů. Nastavitelná retence 1–90 dnů (výchozí 30), 0 vypne sběr; již existující soubory zůstanou. Správce může retenci změnit bez revokace OAuth; nastavení v privátním souboru `monitor-retention.txt` má přednost před `monitor_retention_days` v `local.php`. Retence se uplatní při změně nastavení, zápisu a přehledu; bez provozu se automaticky nespouští. Denní soubory `monitor-YYYY-MM-DD.txt`, maximálně 2 MiB, 0600, ve stávajícím chráněném state_dir. Sběr je best-effort, s omezeným opakováním neblokujícího zámku od v0.8.1, může být neúplný při souběhu, chybě disku nebo dosažení limitu. Nepoužívat HTTP přístupné úložiště.

MCP audit pokrývá autentizované požadavky a ukládá jen čas, známý název operace, kategorii výsledku, HTTP kód, délku JSON vstupu/výstupu a čas zpracování; navíc číselné metriky médií a zámků. Neukládá obsah, ID, URL ani tokeny. Mediální vstup = bajty přijaté sinkem z HTTPS provideru (i u nedokončeného importu) plus potvrzené inline uploady; výstup = ověřené bajty připravené pro čtení/export. Nejde o potvrzení skutečného stažení klientem. JSON a mediální bajty se nesčítají (překrývají se u Base64). Nativní statistiky výhradního zámku evidují pokusy chráněných mediálních operací, čekání a dobu držení do shutdown hooku; samostatně se počítají upstream konflikty a MCP chybové odpovědi. Metriky nejsou globální monitoring běžných webových požadavků nebo TLS provozu. Sběr je součástí vydání od v0.8.0; základní zobrazení doloženo, plná produkční akceptace otevřena.

## Stabilizační změna v0.8.1

Zápis záznamu opakuje pouze kolidující neblokující flock s plánovaným rozpočtem 20 ms, interval 250 µs; při vyčerpání rozpočtu nebo jiné chybě záznam vynechá. Nejde o garantovaný limit celého I/O: plánovač a filesystem mohou prodloužit skutečný čas. Na čtení souhrnu ani změnu retence se retry nepoužívá. OAuth, ACL a mediální guard se nemění. Měřená MCP latence v auditním řádku končí před jeho zápisem; overhead zápisu se měří zvlášť. CI měří integritu, vynechané záznamy a p50/p95/p99/max doby record() s 1, 4 a 8 zapisovači. Výsledky nejsou síťová latence ani SLA. Cíl pro další akceptaci: nejvýše 1 % vynechaných záznamů ve srovnatelném syntetickém scénáři a p95 record() nejvýše 5 ms; nejde o již ověřený produkční limit.

## Doložené výsledky

PR #42: 16250/16250 syntetických zápisů bez ztráty v doložených bězích, nejhorší p95 record() 1,059 ms. PR #51: izolovaný smíšený HTTPS profil 624/624 auditních čtení při zapnutí, 0 nových při vypnutí. Výkonnostní odchylky při 8 klientech vyžadují další měření. Viz [akceptace](RELEASE_READINESS.cs.md). Nejde o SLA. Produkční pruning, reálné přenosy, oprávnění logů a zátěž nadále ověřit na konkrétním hostu.
