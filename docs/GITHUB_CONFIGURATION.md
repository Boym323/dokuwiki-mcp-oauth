# GitHub repository configuration / Nastavení GitHubu

Public repository: Boym323/dokuwiki-mcp-oauth. Suggested values below are **not claims of applied account-level settings**. Community files and templates are present in main since PR #42; their actual GitHub UI behaviour and Dependabot activity require verification; Settings/General, Security, rulesets and About require the maintainer's GitHub UI or an authorized repository-administration API.

## About

- Description: OAuth-protected MCP companion for DokuWiki with native ACL, controlled attachment operations and diagnostics.
- Website: https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/docs/README.md (public documentation only).
- Topics: dokuwiki, dokuwiki-plugin, mcp, model-context-protocol, oauth2, pkce, chatgpt, php, acl, web-security.
- Show releases; avoid linking private deployments or administrative pages.

## Settings and security checklist

| Area | Recommended action |
|---|---|
| General | Keep main default; enable Issues; squash merge; preserve history; delete merged branches only after confirming retained evidence. |
| Community | Use CONTRIBUTING, SECURITY, SUPPORT, CODE_OF_CONDUCT and issue/PR templates. CODEOWNERS routes requests to maintainer; it is not an approval requirement. |
| Wiki / Discussions | Prefer versioned docs as source of truth. Enable Discussions only if the maintainer intends to moderate them; avoid a duplicate Wiki. |
| Security | Enable private vulnerability reporting, dependency graph, Dependabot alerts/security updates and available secret scanning/push protection. Check eligibility and actual status. |
| Dependency updates | Weekly Composer and Actions PRs via dependabot.yml; review before merge. Never automatically update pinned migration baselines. |
| Rulesets | Protect main against deletion and force pushes; require PR and current CI checks, do not require impossible self-approval in single-maintainer repository. Evaluate emergency procedure and independent review before enforcing. |
| Actions | Read-only token by default, release job writes only; do not expose secrets to fork PRs. CI workflows pin external Actions to full commit SHAs; review any pin update and run complete CI. Pins reduce mutable-tag risk, but do not prove all transitive tools or downloads are independently audited. |
| Releases | Stable ZIP with dependencies and SHA-256, immutable existing assets. Stable v1.0.0 published on 2026-12-07; draft staging and publication are separate, no automatic stable publication. Full acceptance remains open. |
| Licence | GPL-2.0-only choice approved for project-owned code; keep original third-party notices and verify the exact installer. Provenance and all distribution rights still require confirmation; public visibility alone grants no rights. |
| Funding | Not configured: no verified funding destination or sponsor consent. |
| Social preview | Use public plugin logo or anonymized screenshot; no production data. |
| Pages | Optional; repository documentation already provides public guides. No duplicate publishing without decision. |

## Required check names

Use the actual successful run to select all nine required checks: `verify (8.4, cli, c)`, `verify (8.5, cli, c)`, `verify (8.4, nginx-fpm, c)`, `verify (8.4, nginx-fpm-opcache-apache, c)`, `verify (8.4, cli, reviewed-latest)`, `verify (8.5, cli, reviewed-latest)`, `php (8.4)`, `php (8.5)` and `artifact_roundtrip`. Enforce strict up-to-date checks in one active main rule, plus require a pull request, block force pushes and deletion. The automated VERSION-only path refuses a missing or incomplete effective rule; actual bypass permissions and tag rules remain separate operator checks. For release tags (v*) restrict update/deletion and force changes; allow authorized new tag creation by the documented release workflow. Do not configure tag creation restrictions without rehearsing the legitimate workflow. Use no routine bypass actors; retain a documented authorized emergency recovery procedure and verify actual settings in the GitHub UI. Do not require release-only jobs on PRs (they are intentionally skipped). Before enforcing a ruleset, test it on a disposable PR and confirm the single-maintainer approval/recovery workflow. Enable private vulnerability reporting and confirm the private channel works; do not assume configuration from SECURITY.md alone.

## Ověření

Správce po aplikaci nastavení zaznamená skutečný stav a datum. Nepovažovat návrh za provedenou změnu. Přehled v [Settings](https://github.com/Boym323/dokuwiki-mcp-oauth/settings), [Security](https://github.com/Boym323/dokuwiki-mcp-oauth/security), [Actions](https://github.com/Boym323/dokuwiki-mcp-oauth/actions). Licence, financování, veřejné kontakty a způsob moderace vyžadují rozhodnutí vlastníka.
