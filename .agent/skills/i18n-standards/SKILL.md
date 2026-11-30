---
name: i18n-standards
description: Enforce pure single-language UI rendering (Khmer and English), prevent mixing languages in UI strings, and manage localization cleanly across all frontend consoles and mobile apps.
---

# UI Dual-Language System Skill (Khmer & English)

## Rule & Guideline
1. **Never Mix Languages in Labels**:
   - ❌ WRONG: `អ៊ីមែល ឬលេខទូរស័ព្ទ (Email or Phone)`
   - ❌ WRONG: `ចាត់តាំងជាង (Assign)`
   - ❌ WRONG: `បោះបង់ (Cancel)`
   - ✅ CORRECT (Khmer active): `អ៊ីមែល ឬលេខទូរស័ព្ទ`, `ចាត់តាំងជាង`, `បោះបង់`
   - ✅ CORRECT (English active): `Email or Phone`, `Assign Technician`, `Cancel`

2. **Language Management Pattern**:
   - Use `useLanguage()` from `LanguageContext`.
   - Default is `'km'` (Khmer).
   - Use `t('namespace.key')` or locale-aware helpers.
   - Always provide a `LanguageSwitcher` button/dropdown in the header.
