---
name: enterprise-data-contracts
description: Enforce dynamic backend API integration, zero hardcoded in-memory mock data, and robust enterprise-grade state handling in UI components.
---

# Enterprise Dynamic Data Integration Skill

This skill guides the implementation of production-grade dynamic data fetching, mutation handling, and state management across all frontend applications (`apps/company-console`, `apps/customer-web`, etc.).

## 1. Shared API Client Contract (`src/lib/api.ts`)
All frontend applications must utilize a typed, centralized API client that:
- Reads `process.env.NEXT_PUBLIC_API_URL || 'http://localhost:4000/api/v1'`
- Extracts user JWT auth token from `localStorage.getItem('fsmp_token')` or cookies
- Injects `Authorization: Bearer <token>` automatically
- Handles 401 Unauthorized by clearing session and redirecting to `/login`
- Provides standard helpers: `api.get()`, `api.post()`, `api.patch()`, `api.delete()`

## 2. Component Data Lifecycle Structure
Whenever authoring or refactoring a UI page:

```tsx
export default function DynamicPage() {
  const [data, setData] = useState<Item[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const fetchData = async () => {
    setIsLoading(true);
    setError(null);
    try {
      const res = await api.get('/endpoint');
      setData(res);
    } catch (err: any) {
      setError(err.message || 'Failed to load data');
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchData();
  }, []);

  if (isLoading) return <LoadingSkeleton />;
  if (error) return <ErrorState message={error} onRetry={fetchData} />;
  if (data.length === 0) return <EmptyState onAction={...} />;

  return <DataDisplay items={data} onRefresh={fetchData} />;
}
```

## 3. Strict Prohibitions
- NEVER declare `const INITIAL_DATA = [...]` in component files as mock fallback.
- NEVER use fake random data generators in component bodies.
- NEVER hardcode tenant IDs or user IDs; extract them from the authenticated session context.
