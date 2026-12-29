<div align="center">

<a href="https://github.com/Kwelie-com/accounting"><img src="https://raw.githubusercontent.com/Kwelie-com/accounting/main/public/css/kwelie_logo.png" alt="KWELIE" width="160"/></a>

# KWELIE AIChat

**Conversational AI assistant for KWELIE — reads your books, posts entries, and manages your accounts behind role-checked confirmations.**

[![Version](https://img.shields.io/badge/version-1.38-blue.svg)](https://github.com/Kwelie-com/AIChat/tags)
[![License](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](./LICENSE)
[![Part of KWELIE](https://img.shields.io/badge/part%20of-KWELIE-0F5C46.svg)](https://github.com/Kwelie-com/accounting)

</div>

## About

AIChat is a conversational AI assistant for the
[KWELIE accounting system](https://github.com/Kwelie-com/accounting). It reads
your books and — with writes enabled — posts journal entries and manages
accounts, VAT, periods, users, and the dashboard. Every write happens behind
a role-checked confirmation card, so the AI can never post anything you
haven't approved. It runs on a **local Ollama** model by default, with
optional OpenAI-compatible cloud providers.

## Features

- **Reads your books** — accounts, journal entries, transactions, VAT,
  financial periods, and users, with natural-language answers.
- **Safe writes** — posts entries and manages accounts, VAT, periods, users,
  and the dashboard, each behind a role-checked confirmation card.
- **Module awareness** — drives the Bank and Client modules and
  receipt-scanning workflows through their declared AI actions.
- **Receipt vision** — reads a receipt image, matches it to an unreconciled
  bank line, reconciles it, and attaches the receipt in one flow.
- **Document input** — accepts images plus PDF, text, CSV, JSON, and XML
  files; PDFs with a text layer are read via `pdftotext`, scanned pages are
  rendered for a vision model.
- **Document store** — lists, fetches, attaches, unassigns, and deletes files
  in the core attachment store.
- **Web search** — optional live web lookup.
- **Thinking-model toggle** — an optional "Disable thinking" switch for
  Qwen3-style models served by exllamav3/tabbyAPI.

## Installation

1. Copy this folder into your KWELIE instance's `private/modules/AIChat/`.
2. Activate the module under **Administrator → Module Manager**.
3. Point the assistant at your model provider (local Ollama by default, or an
   OpenAI-compatible endpoint).

## Links

- [KWELIE accounting system (core)](https://github.com/Kwelie-com/accounting)
- [Kwelie-com organization](https://github.com/Kwelie-com)
- [kwelie.com](https://kwelie.com) — managed hosting for KWELIE

## License

AGPL-3.0 — see [LICENSE](./LICENSE). The KWELIE name and logo are trademarks
of Kwelie-com.