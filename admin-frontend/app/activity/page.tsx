"use client";

import { useQuery } from "@tanstack/react-query";
import { RefreshCw, Search } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage } from "@/lib/i18n";
import { orderStatusLabelKey, userRoleLabelKey } from "@/lib/labels";
import { formatDateTime } from "@/lib/utils";
import type { ActivityLogItem } from "@/types";

export default function ActivityLogsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();

  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  const logsQuery = useQuery({
    queryKey: ["admin-activity-logs", { q: searchQuery, page }],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "25");
      if (searchQuery) params.set("q", searchQuery);
      return api.get<ActivityLogItem[]>(`/admin/activity-logs?${params.toString()}`);
    },
    enabled: Boolean(session.token),
  });

  function handleSearch(event: FormEvent) {
    event.preventDefault();
    setPage(1);
    setSearchQuery(searchInput.trim());
  }

  const logs = logsQuery.data?.data ?? [];
  const meta = logsQuery.data?.meta;

  return (
    <AdminShell title={t("activity.title")} subtitle={t("activity.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
          <form onSubmit={handleSearch} className="flex flex-1 flex-wrap gap-2.5">
            <div className="relative min-w-[220px] flex-1">
              <Search
                className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted"
                aria-hidden
              />
              <input
                type="search"
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
                placeholder={t("common.search")}
                className="h-10 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </div>
            <Button type="submit">{t("common.search")}</Button>
          </form>

          <Button
            variant="outline"
            size="sm"
            onClick={() => void logsQuery.refetch()}
          >
            <RefreshCw className="h-3.5 w-3.5" aria-hidden />
            {t("common.refresh")}
          </Button>
        </div>

        {logsQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : logsQuery.isError ? (
          <ErrorState
            message={logsQuery.error?.message}
            onRetry={() => void logsQuery.refetch()}
          />
        ) : logs.length === 0 ? (
          <EmptyState
            title={t("activity.empty")}
            actionLabel={t("common.refresh")}
            onAction={() => {
              setSearchInput("");
              setSearchQuery("");
              setPage(1);
            }}
          />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[700px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("orders.colNumber")}</th>
                      <th className="px-4 py-3">{t("common.status")}</th>
                      <th className="px-4 py-3">{t("activity.colActor")}</th>
                      <th className="px-4 py-3">{t("activity.colNote")}</th>
                      <th className="px-4 py-3">{t("common.createdAt")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {logs.map((item) => (
                      <tr key={item.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 font-bold text-foreground">
                          {item.orderNumber ?? "—"}
                        </td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={item.status}
                            label={t(orderStatusLabelKey(item.status))}
                          />
                        </td>
                        <td className="px-4 py-3 text-xs">
                          <p className="font-semibold text-foreground">
                            {item.actorName ?? "—"}
                          </p>
                          {item.actorRole && (
                            <p className="text-muted">
                              {t(userRoleLabelKey(item.actorRole))}
                            </p>
                          )}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted">
                          {item.note ?? "—"}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted">
                          {formatDateTime(item.occurredAt, locale)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>
    </AdminShell>
  );
}
