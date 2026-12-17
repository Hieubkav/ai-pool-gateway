# AGENTS.md — AI Pool Gateway Engineering Rules

This repository powers a **multi-tenant SaaS AI Chatbot Gateway** (Laravel 11, Groq + Cloudflare Workers AI Pool, Hybrid CloudRAG, Semantic FAQ Cache, Hallucination Guard, and Structured JSON Chatbox Pipeline).

Every agent or contributor working in this codebase **MUST** obey the rules below.

---

## 1. STRICT ANTI-HARDCODE & MULTI-TENANT SAAS RULE (ZERO EXCEPTIONS)

This chatbot platform is sold to **any business in any industry** (IT/Web, Dental, Real Estate, E-commerce, Spa, Education, F&B, Clinics, SaaS, etc.).

**NEVER hardcode tenant-specific data in `app/Services/`, `app/Http/Controllers/Api/`, or `config/`:**
- **NO hardcoded brand/company names** (e.g., `Satek`, `SmileCare`, or any single client's brand) in prompts, regexes, name blacklists, or refusal messages.
  - Extract brand names dynamically from the tenant's `role`, `system_prompt`, or `<knowledge_base>` URLs/headers.
- **NO hardcoded package/SKU/product names** (e.g., `Web0–Web3`, `Web Tặng`, `Landing Page`, `Business 1–4`, `Email Start`, `VPS`) in RAG, guard, recall, or summary extractors.
  - Detect SKUs generically (e.g., alphanumeric codes `[a-z]{2,14}\d{1,3}` validated against the tenant's corpus vocabulary) and capture package selections structurally (`chốt/chọn gói <name>`).
- **NO hardcoded contact info, hotlines, emails, tax IDs, URLs, or street addresses** (e.g., `0988434937`, `info@satek.vn`, `Phan Huy Chú`, `Tân An`) in guard or language checks.
  - Always derive hotlines, emails, URLs, and addresses dynamically from the tenant's `<knowledge_base>` / `<qna_list>` / `system_prompt`.
- **NO hardcoded industry-only assumptions** in UX wording or routing:
  - Honor the tenant's FE BotConfig (`role`, `pronoun`, `response_style`, `response_length`, `instructions`, `fallback`) as the single source of truth — never override FE config to force promotions, sales pitches, or web-agency phrasing on unrelated industries.
- **Where sample data IS allowed:** ONLY inside `tests/`, Admin Simulator seed presets (`SimulatorProfile::presetAttributes()`), and FE import/export format docs. Never leak test fixtures into runtime services.

---

## 2. ARCHITECTURE & DESIGN PATTERN GUARDRAILS

Do **NOT** degrade the codebase into god classes or piled-up inline regex hacks. Follow the established patterns:

1. **Gateway Request Pipeline (`app/Services/Gateway/Stages/*`):**
   - Keep `CfGatewayService` thin; add request-level gates as dedicated Stage classes (`SecurityAndMediaStage`, `FaqCacheStage`, `AbuseBurstStage`, `FastRouterStage`, `UpstreamExecutionStage`).
2. **Facade + Reply Post-Processor Pipeline (`app/Services/Satek/ReplyPostProcessors/*`):**
   - `SatekChatGuardService` is a **Facade** (~600 lines max). Do NOT dump new reply transformations directly into `SatekChatGuardService`.
   - Every deterministic reply transformation belongs in a cohesive, single-responsibility class implementing `ReplyPostProcessorInterface`:
     - `ChatboxFormattingProcessor`: Unicode/currency/phone formatting, literal `\n`, packed bullet splitting, text-only media stripping.
     - `ContactCtaGuardProcessor`: redundant phone/name CTA removal & cliffhanger stripping.
     - `MemoryRecallUxProcessor`: self-lead/spec recall repair & contextual humanization.
     - `StyleAndRegisterProcessor`: response style (`friendly`, `professional`, `direct`, `consultative`) & pronoun register (`warm`, `formal_peer`, `formal_corp`, `casual`) enforcement.
3. **Backward Compatibility & Safety:**
   - Preserve existing public method signatures and constructor defaults so Laravel DI and existing callers/tests never break.
   - Whenever changing chunking, RAG indexing, or FAQ cache isolation logic, **bump cache/hash versions** (`SatekChatGuardService::KB_HASH_ALGO_VERSION` and `SatekCloudRagService` cache key `satek_cloud_rag:vN`) so stale cached entries auto-invalidate on deploy.
4. **Domain-Agnostic Verification:**
   - Every bug fix in `app/Services/` must include regression tests covering **both** the reported scenario **and** a non-web / multi-tenant check (e.g., Dental, Fashion, Real Estate) when relevant.

---

## 3. SCOPE & DEPLOYMENT HYGIENE

- **Read-only sibling repos:** Never modify `Satek-Manage-BE` or `Satek-Client-FE` when working in this repository.
- **Mandatory pre-commit & pre-push verification:**
  - `.husky/pre-commit` enforces **VietLint** (`php tools/viet-lint/bin/viet-lint.php check --preset=ci --staged` + cross-layer `--group=ssot` & `--group=dup` gates). Commits with SSOT drift, cross-layer copy-paste, multi-tenant hardcoding, or architecture boundary violations are blocked automatically.
  - Run `composer lint:arch` (or `composer lint:arch:strict`) and `php artisan test` and confirm 100% pass before committing/pushing to `master`.
- **Production sync:** After pushing to `master`, verify remote HEAD on `vietnix-host69:~/free-api.vitrasau.info.vn` and run `php artisan optimize:clear`.
- **Windows PowerShell 5.1:** Use `;` (never `&&`) locally and pipe PHP scripts via `Get-Content ... -Raw | ssh ... php` to avoid variable interpolation issues.
