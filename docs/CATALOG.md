# DokuWiki catalog submission draft

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**Stable [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) is publicly released.** Catalogue submission has not occurred and requires separate confirmation of the prerequisites below.

[Čeština](CATALOG.cs.md) | **English**

[Home](../README.en.md)

Not submitted yet.

## Before submission

- Download the public ZIP again and verify SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`; confirm all distribution rights.
- Validate real ChatGPT connectivity on an isolated wiki and complete an independent security review.
- Check whether the plugin ID mcpoauth is available.
- Use a maintainer account on dokuwiki.org and create plugin:mcpoauth using the current catalog template.
- Add a contact email only with maintainer consent; upload the public icon or a sanitized screenshot from a test wiki.

## Proposed metadata

```text
====== MCP OAuth Plugin ======

---- plugin ----
description: Connect DokuWiki to ChatGPT over MCP and OAuth with read access and explicitly restricted writes.
author     : Boym323
type       : admin
lastupdate : 2026-12-04
depends    : mcp
tags       : mcp, oauth, api, ai, authentication
downloadurl: https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v1.0.0/mcpoauth-v1.0.0.zip
sourcerepo : https://github.com/Boym323/dokuwiki-mcp-oauth
bugtracker : https://github.com/Boym323/dokuwiki-mcp-oauth/issues
----

Guide for v1.0.0; verify the published stable release before installation. Requires PHP 8.4 and the original MCP plugin. Each hosting environment requires separate validation.

Documentation: [[https://github.com/Boym323/dokuwiki-mcp-oauth|Čeština]] · [[https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/README.en.md|English]]
```

The download URL must point to the actual release ZIP including Composer dependencies, not an automatically generated source archive. lastupdate must match the date in plugin.info.txt. DokuWiki compares dates, not semantic versions; releases on the same day are not distinguished by its automatic update check. Do not invent a future release date; use the MCP OAuth semantic-version updater or manual installation of a verified ZIP for same-day updates.

Icon: [logo.svg](../logo.svg). The catalog thumbnail remains the default until a public catalog entry includes it.

Reference: https://www.dokuwiki.org/plugins
