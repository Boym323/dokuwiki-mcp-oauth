# Kompatibilita

**Čeština** | [English](COMPATIBILITY.en.md) · [Rozcestník](README.md)

Stav důkazů k 7. 12. 2026; nikoli záruka všech kombinací. Stabilní [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), commit `db09e634ea2d13685765e2193cce1e02f54941d0`.

| Prostředí | Úroveň ověření | Omezení |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4 a 8.5 CLI, Ubuntu CI | E2E a knihovní matice PASS | syntetická data a lokální HTTPS |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4 | dvě konfigurace včetně OPcache PASS | izolované CI, nikoli produkční hosting |
| Debian 13 + Nginx/PHP-FPM 8.4 | interní nativní HTTPS E2E a izolovaná obnova staršího kandidáta PASS | přesný vydaný ZIP dosud na tomto hostu nepřetestován; RAR SKIP, skutečný klient neověřen |
| Synology Web Station, PHP 8.4, Mort c | základní živá akceptace vydané v1.0.0 | úplná zátěž, obnova, instalované hashe a přenosy otevřené |
| Apache/PHP-FPM | cílená TLS/UID sonda PASS | plná Apache E2E neověřena |
| Ostatní vydání DokuWiki, PHP pod 8.4 | nepokryto | přesný guard médií; PHP pod 8.4 nesplňuje požadavek Composeru |

Přesný vydaný commit: [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) a [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) 7/7 PASS včetně artifact roundtrip; samostatná anonymní API akceptace nedoložena. Skutečné klientské přenosy, nezávislý audit a distribuční práva zůstávají otevřené.

Nevydaná oprava pro Mort 2026-07-14d rozšiřuje pouze přesný allowlist. [Porovnání upstreamu c→d](https://github.com/dokuwiki/dokuwiki/compare/release-2026-07-14c...release-2026-07-14d) obsahuje jen VERSION a změnu zpracování data v doku.php, bez změn mediálních ACL nebo správy médií. Kladné a záporné kontraktové testy jsou doplněny; skutečný integrační retest Mort d a produkční akceptace zůstávají otevřené. Matice PASS pro Mort c není důkazem E2E na Mort d.

Upstream MCP v rozšířeném CI je připnut na `c44faefa170c63435ccd19c3a25e84e2e2a24c53`; naměřený SHA-256 archivu Mort c není nezávislé ověření jeho původu. Po změně DokuWiki nebo upstreamu znovu prověřit ACL a mediální guard; nepovolovat neznámou kombinaci automaticky.

Důkazy: [vydání 1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), [příprava původního artefaktu](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846), [historická akceptace 0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494). Klientská podpora OAuth, fileParams a pickeru závisí na konkrétním klientovi a účtu, nikoli pouze na PHP. Viz [instalace](INSTALACE.cs.md), [akceptace](RELEASE_READINESS.cs.md).

## Automatizace kompatibility upstreamu (kandidát v1.0.1)

`upstream-compatibility.yml` denně vyhledá originální stabilní instalační archiv, ověří tag, přesný commit, VERSION, velikost a digest z oficiálního GitHub API; odmítne nejasná metadata a nebezpečné archivní cesty. Na izolovaných GitHub runner prostředích PHP 8.4/8.5 s pouze čtecím oprávněním spouští současný integrační smoke suite včetně OAuth, mediálních ACL, historie, guardu, příloh, importu, Chromium a lokálního zatížení. Historické migrační scénáře zůstávají na připnutém Mort c. Neznámá verze se povolí jen v dočasném testovacím checkoutu po ověření záporné kontroly, nikoli v main. Oddělená důvěryhodná úloha po PASS obou profilů znovu načte metadata a připraví pouze draft PR s registrem a digestem; nečte ani nespouští testovací artefakty. Vyžaduje oprávnění GitHub Actions vytvořit PR; GITHUB_TOKEN může potlačit automatické spuštění CI návrhu, proto správce musí před merge ověřit/spustit povinné PR CI a provést revizi upstream změn. Automatický merge je nově povolen pouze podle níže uvedené politiky; automatické vydání pouze podle samostatné úzké politiky; bez automatického nasazení. Při chybě zůstává produkční gate uzavřen; log CI popíše důvod. SHA-256 od GitHub API není nezávislý podpis. Mort d v běžném CI nově používá originální archiv. Metadata oficiálního GitHub API (CI discover 48387751235): asset 849850335, 4168460 B, SHA-256 `7fcbffd115f53155525f243e591b492198df47c7244fc67a47cbe767e4a608b1` připnut v registru; ověření skutečných bajtů a integrační testy nového headu zatím čekají. Plánovaná kontrola spouští E2E při nové nebo dosud nepřipnuté verzi, ruční a PR běhy i pro známou verzi. Výsledky nové automatizace zatím neověřeny.

## Automatické schválení kompatibility

Vlastník schválil úzce vymezenou výjimku. Pouze následující písmeno opravného vydání ve stejném datu a názvu DokuWiki, původní připnutá základna, shodné Git tree objekty všech souborů kromě VERSION a shodný obsah originálních instalačních archivů po bezpečné extrakci (včetně normalizovaných režimů souborů) umožní automatickou politiku. Jakákoli změna funkčního souboru, nové vydání jiné řady, chybějící digest či nejasná identita zůstává pro správce.

Oddělená čtecí úloha porovnává archivy bez spuštění upstream kódu. Důvěryhodná úloha z main při dalším běhu ověří autorství a přesný jediný commit návrhu, jeho rodiče, všechny očekávané bajty pěti souborů, původní úspěšný běh, všechna povinná CI na přesném headu, aktuální main a aktivní GitHub pravidlo strict status checks. Pak může změnu označit jako připravenou a požádat GitHub o squash merge s očekávaným head SHA. Nevytváří falešný review vlastního PR a nepoužívá admin override. Pokud GitHub vyžaduje lidský review, schválení workflow, přísné pravidlo není doloženo, main se změnil nebo CI selhalo, automatický merge neproběhne. Chybějící CI lze vyvolat podporovaným workflow_dispatch; pokud již čeká na schválení GitHubu, pravidlo se neobchází. Token musí umožnit vytvoření PR, dispatch a merge; nastavení repozitáře zde nebylo měněno. Merge přes GITHUB_TOKEN může potlačit následné push CI; automatické vydání vyžaduje skutečná úspěšná main CI a při absenci běhu používá explicitní dispatch; ruční staging nadále vyžaduje main push CI. Automatický merge může spustit samostatné automatické opravné vydání pouze při splnění všech bran v [postupu vydávání](RELEASING.cs.md); neznamená instalaci ani nezávislý audit. Praktická zkouška automatického merge čeká na akceptaci.
