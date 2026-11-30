# Enterprise-Grade Dynamic Data & Anti-Hardcoding Standard

> **STRICT ENTERPRISE MANDATE:** 
> Antigravity MUST NEVER use static hardcoded in-memory arrays (e.g. `INITIAL_INVOICES`, `INITIAL_ITEMS`, `MOCK_TECHNICIANS`, fake static numbers) to render UI screens. This platform is an enterprise-grade SaaS & Service Marketplace; hardcoding static mock data creates dead, non-production code.

---

## 1. Core Principles of Dynamic Enterprise Architecture

1. **Zero Static Mock Arrays in Production Components:**
   - UI pages and components MUST NOT define static constant data arrays as their primary state.
   - All data rendered on screen must originate dynamically from the backend REST/WebSocket APIs or database models.

2. **Full Lifecycle UI Handling:**
   - Every screen that reads data must implement 4 essential states:
     - **Loading State:** Clean skeleton or spinner (`isLoading`).
     - **Error State:** User-friendly localized error display with a retry button (`error`, `onRetry`).
     - **Empty State:** Localized empty state illustration/message with a primary action button when zero records exist (`data.length === 0`).
     - **Success State:** Dynamic rendering of live backend entities.

3. **Real API Mutations & Cache Invalidation:**
   - Any user action (e.g., Stock In/Out, Assign Technician, Invite Member, KHQR generate, Connect Bot) MUST perform a real HTTP request (`POST`, `PATCH`, `PUT`, `DELETE`) to `@fsmp/api`.
   - On mutation success, the local view must immediately refresh from the server.

4. **Proactive Inquiries for Missing Business Domain Data:**
   - Whenever a feature requires domain knowledge, specific business rates, commission percentages, or operational presets that are not specified in the schema or requirements:
     - **DO NOT** fabricate hardcoded constants silently.
     - **ASK THE USER** directly to confirm the configuration or provide options.

5. **Seed Data Belongs in Database, Never in UI Files:**
   - Initial demo records, sample services, and test scenarios must be defined strictly in `packages/database/prisma/seed.ts` or database migration fixtures, never inside `.tsx` UI components.
