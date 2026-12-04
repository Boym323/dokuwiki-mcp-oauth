# Vydávání verzí

**Čeština** | [English](RELEASING.en.md) · [Rozcestník](README.md)

## Před vydáním

1. Vlastník schválí rozsah a cílovou SemVer verzi. Odlišit serverový PHP plugin od verze aplikace klienta. Pro v1.0.0 uzavřít [brány vydání](RELEASE_READINESS.cs.md).
2. V samostatném PR sladit VERSION, plugin.info.txt, CZ/EN návody, Composer lockfile (pokud se mění), oba changelogy a přesný stable tag/publikační workflow. Nevydané změny přesunout do nové sekce, zachovat starou historii. Datum katalogu musí odpovídat plugin.info.txt, nikoli uměle posunutému datu.
3. Ověřit přesný head a aktuální base, všechny povinné CI včetně PHP 8.4/8.5 E2E a round-trip artefaktu. Změny updateru ověřit s publikovaným předchůdcem a rollbackem. Pozor na povinný mezikrok v0.8.1 pro přechod na PSR-7 3.x.
4. Po schválení sloučit. Publikační job smí běžet jen pro určený main a přesný commit po úspěšném CI. Plánovaná obnova sleduje pouze výslovný stabilní tag; existující release, nejasný stav nebo API chyba nesmí přepsat asset.
5. Ověřit tag/commit, skutečný instalační ZIP s vendor, SHA-256 a stav release. Automatický source ZIP není instalátor. Stávající publikované assety nepřepisovat; opravu vydat pod novou verzí.

## Provoz

Instalaci schvaluje správce cílového prostředí: zálohovat kód, conf/data a privátní OAuth stav konzistentně, odstavit provoz a workery podle [aktualizace](AKTUALIZACE.cs.md), restartovat a ověřit verzi, identitu, scope, ACL, guard, čtení, povolené testovací operace a monitoring. Při chybě použít ověřený rollback; návrat kódu neobnovuje data. Výsledek, důkaz a zbývající riziko evidovat v autorizované provozní dokumentaci. Pouhé vydání není nasazení.

Veřejná licence a katalog vyžadují vlastní rozhodnutí a [kontrolu](CATALOG.cs.md). Žádné automatické vydání v1.0.0 pouze na základě zeleného CI.

## Předběžné vydání RC a numerický kandidát

Publikovaný v1.0.0-rc.1 zůstává neměnný testovací prerelease. Nový numerický kandidát v1.0.0 je nevydaný; push, PR i ruční spuštění CI vytvářejí pouze ověřovaný artefakt, všechny joby mají nejvýše contents: read. RC publikační job je odstraněn a stabilní automatická obnova zůstává vypnutá. Nahraný artefakt obsahuje skutečný předem sestavený a migračně testovaný ZIP, jeho SHA-256, candidate-manifest.json s commitem/stromem a hash každého souboru, a dvojjazyčné release notes. Roundtrip ověří identitu revize, manifest i SHA-256. Nikdy tento vývojový ZIP nenasazovat na produkci. Po splnění bran a schválení vlastníkem připravit výslovný fail-closed mechanismus publikace přesného ověřeného main artefaktu; nesmí znovu sestavit jiné neauditované bajty, přepsat release ani povolit schedule před schválením. Tag a datum publikace musí odpovídat skutečnému kandidátu. Změny kandidáta vyžadují odpovídající retest a nezávislou revizi.
