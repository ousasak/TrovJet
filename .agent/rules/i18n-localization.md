# UI Localization & Dual-Language Standards (i18n)

> **STRICT REQUIREMENT:** Antigravity MUST NEVER mix two languages together in any single UI label, placeholder, button, or header (e.g. NEVER write `"អ៊ីមែល ឬលេខទូរស័ព្ទ (Email or Phone)"` or `"ចាត់តាំងជាង (Assign)"`).

## 1. Principles of Dual-Language UI
1. **Single-Language Render per Active Locale**:
   - When the user selects **Khmer (`km`)**: The UI MUST render ONLY clean, natural Khmer text.
   - When the user selects **English (`en`)**: The UI MUST render ONLY clean English text.
   - Default platform locale is always **Khmer (`km`)** as per specification (`SCR-A01`).
2. **Persistence**:
   - The user's selected language MUST be stored in `localStorage` (`fsmp_lang`) and managed via `LanguageContext`.
3. **No Hardcoded Bimodal Strings**:
   - All text must come from centralized dictionary keys (`t('auth.email')`, `t('nav.dispatch')`, etc.) or structured locale objects `{ km: '...', en: '...' }`.
   - A language toggle (`LanguageSwitcher`) must be available in top bars and layout headers.
