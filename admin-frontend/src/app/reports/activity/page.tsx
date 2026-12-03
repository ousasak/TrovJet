"use client";

import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { RefreshButton } from "@/components/shared/refresh-button";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { orderStatusLabelKey, userRoleLabelKey } from "@/lib/labels";
import { formatDateTime } from "@/lib/utils";
import type { ActivityLogItem, FinancialAuditLogItem, UserRole } from "@/types";

export default function ActivityLogsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();

  const [source, setSource] = useState<"orders" | "audit">("orders");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  const logsQuery = useQuery({
    queryKey: ["admin-activity-logs", { source, q: searchQuery, page }],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("source", source);
      params.set("page", String(page));
      params.set("per_page", "25");
      if (searchQuery) params.set("q", searchQuery);
      return api.get<(ActivityLogItem | FinancialAuditLogItem)[]>(
        `/admin/activity-logs?${params.toString()}`,
      );
    },
    enabled: Boolean(session.authenticated),
  });

  const logs = logsQuery.data?.data ?? [];
  const meta = logsQuery.data?.meta;

  return (
    <AdminShell title={t("activity.title")} subtitle={t("activity.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <RefreshButton
              onRefresh={() => logsQuery.refetch()}
              isFetching={logsQuery.isFetching}
            />
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("common.search")}
          />

          <FilterSelect
            label={t("common.filter")}
            value={source}
            includeAll={false}
            onChange={(val) => {
              setSource(val as "orders" | "audit");
              setPage(1);
            }}
            options={[
              { value: "orders", label: t("activity.sourceOrders") },
              { value: "audit", label: t("activity.sourceAudit") },
            ]}
          />

          <FilterResetButton
            visible={Boolean(searchInput.trim() || searchQuery)}
            onReset={() => {
              setSearchInput("");
              setSearchQuery("");
              setPage(1);
            }}
          />
        </FilterBar>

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
        ) : source === "audit" ? (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[760px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("common.actions")}</th>
                      <th className="px-4 py-3">{t("common.status")}</th>
                      <th className="px-4 py-3">{t("activity.colActor")}</th>
                      <th className="px-4 py-3">{t("activity.colNote")}</th>
                      <th className="px-4 py-3">{t("common.createdAt")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {(logs as FinancialAuditLogItem[]).map((item) => (
                      <tr key={item.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 font-mono text-xs font-bold text-foreground">
                          {item.action}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted">
                          <span className="font-semibold text-foreground">{item.entityType}</span>{" "}
                          #{item.entityId}
                        </td>
                        <td className="px-4 py-3 text-xs">
                          <p className="font-semibold text-foreground">
                            {item.actorName ?? "—"}
                          </p>
                          {item.actorRole && (
                            <p className="text-muted">
                              {t(userRoleLabelKey(item.actorRole as UserRole))}
                            </p>
                          )}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted">
                          {item.reason ?? item.requestReference ?? "—"}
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
                    {(logs as ActivityLogItem[]).map((item) => (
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
                              {t(userRoleLabelKey(item.actorRole as UserRole))}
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
