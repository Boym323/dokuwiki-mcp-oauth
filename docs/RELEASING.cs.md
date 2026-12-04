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

## Předběžné vydání RC

v1.0.0-rc.1 je testovací kandidát, nikoli stabilní release. Během RC etapy je plánovaná stabilní obnova vypnutá. Merge a push vytvářejí pouze ověřený CI artefakt, nikoli veřejné vydání. Teprve po zvláštním schválení spustí správce ručně workflow na aktuálním main s `publish_rc=true`; všechny čtyři E2E větve a roundtrip musejí projít. Job ověří main SHA a VERSION, existující stabilní v0.8.2 a skutečný stav API (pouze 404 dovolí vytvoření); publikuje jako prerelease bez příznaku latest. Assety se nepřepisují. Stabilní 1.0.0 vyžaduje samostatný PR, uzavření bran a obnovení výslovného stabilního mechanismu.
