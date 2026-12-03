"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertCircle,
  CheckCircle2,
  ChefHat,
  Minus,
  MoreHorizontal,
  PauseCircle,
  Pencil,
  Plus,
  Printer,
  ReceiptText,
  Search,
  ShoppingBag,
  Star,
  Tag,
  Trash2,
  Truck,
  User,
  Utensils,
  Wallet,
  X,
} from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { useLanguage } from "@/components/providers/language-provider";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { RefreshButton } from "@/components/shared/refresh-button";
import { ThermalReceiptModal } from "@/components/shared/thermal-receipt-modal";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { tableStatusLabelKey } from "@/lib/labels";
import { useStore } from "@/lib/store";
import { cn, formatKhr, formatUsd, resolveMediaUrl } from "@/lib/utils";
import { API_BASE_URL, api } from "@/services/client";
import { settleTableSessionTab } from "@/services/pos-tabs.service";
import { useAuthSession } from "@/stores/auth-store";
import type {
  AdminFood,
  AdminOrder,
  AdminShop,
  CashShiftRecord,
  CouponValidationResult,
  DiningSessionBill,
  DiningTableRecord,
  PaymentMethod,
  PosQuote,
  TablesBoardResponse,
} from "@/types";
import { PosCheckoutModal, type CheckoutConfirmPayload } from "./_components/pos-checkout-modal";
import { PosHeldOrdersModal } from "./_components/pos-held-orders-modal";
import { PosOpenTabsModal } from "./_components/pos-open-tabs-modal";
import { PosRecentOrdersModal } from "./_components/pos-recent-orders-modal";
import { QuickCloseShiftModal, QuickOpenShiftModal } from "./_components/pos-shift-modal";
import { PosTablePickerModal } from "./_components/pos-table-picker-modal";
import {
  heldOrdersStore,
  roundUsd,
  type CartLine,
  type CashRegisterSummary,
  type HeldPosOrder,
  type PosFulfilment,
} from "./_components/pos-types";

const POS_INITIAL_ITEMS = 36;

export default function PosPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);
  const searchInputRef = useRef<HTMLInputElement | null>(null);

  const [selectedCategory, setSelectedCategory] = useState<string>("");
  const [searchQuery, setSearchQuery] = useState("");
  const [visibleLimit, setVisibleLimit] = useState(POS_INITIAL_ITEMS);
  const [cart, setCart] = useState<CartLine[]>([]);
  const [fulfilment, setFulfilment] = useState<PosFulfilment>("pickup");
  const [selectedTableId, setSelectedTableId] = useState<string>("");
  const [guestCount, setGuestCount] = useState<string>("2");
  const [customerName, setCustomerName] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [deliveryStreet, setDeliveryStreet] = useState("");
  const [deliveryDistrict, setDeliveryDistrict] = useState("Phnom Penh");

  const [showCustomerFields, setShowCustomerFields] = useState(false);
  const [showCouponField, setShowCouponField] = useState(false);
  const [showNotesField, setShowNotesField] = useState(false);
  const [showStockOptions, setShowStockOptions] = useState(false);

  const [couponInput, setCouponInput] = useState("");
  const [appliedCoupon, setAppliedCoupon] = useState<string | null>(null);
  const [couponFeedback, setCouponFeedback] = useState<{ kind: "success" | "error"; message: string } | null>(null);

  const [notes, setNotes] = useState("");
  const [stockOverride, setStockOverride] = useState(false);
  const [stockOverrideReason, setStockOverrideReason] = useState("");
  const [submitGuardError, setSubmitGuardError] = useState<string | null>(null);
  const [statusBanner, setStatusBanner] = useState<string | null>(null);

  const [customizingFood, setCustomizingFood] = useState<AdminFood | null>(null);
  const [draftSelections, setDraftSelections] = useState<Record<string, string>>({});
  const [draftAddons, setDraftAddons] = useState<string[]>([]);
  const [draftNote, setDraftNote] = useState("");

  const [shiftModalOpen, setShiftModalOpen] = useState(false);
  const [reopenCheckoutAfterShift, setReopenCheckoutAfterShift] = useState(false);
  const [closeShiftModalOpen, setCloseShiftModalOpen] = useState(false);
  const [checkoutOpen, setCheckoutOpen] = useState(false);
  const [settlingOrder, setSettlingOrder] = useState<AdminOrder | null>(null);
  const [settlingTabTable, setSettlingTabTable] = useState<DiningTableRecord | null>(null);
  const [heldModalOpen, setHeldModalOpen] = useState(false);
  const [openTabsModalOpen, setOpenTabsModalOpen] = useState(false);
  const [tablePickerOpen, setTablePickerOpen] = useState(false);
  const [recentHistoryOpen, setRecentHistoryOpen] = useState(false);
  const [editingNoteKey, setEditingNoteKey] = useState<string | null>(null);
  const [confirmClearCartOpen, setConfirmClearCartOpen] = useState(false);

  const [receiptTarget, setReceiptTarget] = useState<
    | { mode: "order"; order: AdminOrder }
    | { mode: "preliminary" | "final"; bill: DiningSessionBill }
    | null
  >(null);

  const heldOrders = useStore(heldOrdersStore);

  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null;
      const inEditable =
        target &&
        (["INPUT", "TEXTAREA", "SELECT"].includes(target.tagName) || target.isContentEditable);

      if ((e.key === "/" || e.key === "F2") && !inEditable) {
        e.preventDefault();
        searchInputRef.current?.focus();
      }
    };
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, []);

  const shopQuery = useQuery({
    queryKey: ["public-shop-menu"],
    queryFn: async () => {
      const res = await api.get<AdminShop & { foods: AdminFood[]; menuCategories: string[] }>("/shop");
      return res.data;
    },
    enabled,
  });

  const recentPosQuery = useQuery({
    queryKey: ["pos-recent-orders"],
    queryFn: async () => {
      const res = await api.get<AdminOrder[]>("/pos/orders?channel=pos&per_page=15");
      return res.data;
    },
    enabled,
  });

  const currentShiftQuery = useQuery({
    queryKey: ["cashier-current-shift"],
    queryFn: async () => {
      const res = await api.get<{
        activeShift: CashShiftRecord | null;
        registers?: CashRegisterSummary[];
      }>("/admin/cashier/shifts/current");
      return res.data;
    },
    enabled,
  });

  const tablesQuery = useQuery({
    queryKey: ["admin-tables-board", "pos-selector"],
    queryFn: async () => {
      const res = await api.get<TablesBoardResponse>("/admin/tables");
      return res.data;
    },
    enabled,
    refetchInterval: 8_000,
  });

  const activeShift = currentShiftQuery.data?.activeShift ?? null;
  const registers = currentShiftQuery.data?.registers ?? [];

  const allFloors = useMemo(() => tablesQuery.data?.floors ?? [], [tablesQuery.data?.floors]);
  const allTables = useMemo(() => tablesQuery.data?.tables ?? [], [tablesQuery.data?.tables]);
  const selectableTables = useMemo(
    () =>
      allTables.filter(
        (tbl) => tbl.isActive && ["AVAILABLE", "OCCUPIED", "BILL_REQUESTED"].includes(tbl.status)
      ),
    [allTables]
  );
  const openTabsCount = useMemo(
    () => allTables.filter((tbl) => tbl.currentSession !== null).length,
    [allTables]
  );
  const chosenTable = useMemo(
    () => selectableTables.find((tbl) => String(tbl.id) === selectedTableId) ?? null,
    [selectableTables, selectedTableId]
  );

  const activeTabSessionId =
    fulfilment === "dine_in" ? (chosenTable?.currentSession?.id ?? null) : null;

  const activeTabBillQuery = useQuery({
    queryKey: ["pos-active-tab-bill", activeTabSessionId],
    enabled: enabled && Boolean(activeTabSessionId),
    queryFn: async () => {
      const res = await api.get<DiningSessionBill>(
        `/admin/table-sessions/${activeTabSessionId}/bill`
      );
      return res.data;
    },
  });

  const activeTabItems = useMemo(() => {
    if (!activeTabBillQuery.data?.orders) return [];
    return activeTabBillQuery.data.orders.flatMap((ord) =>
      ord.items
        .filter((item) => !item.isCancelled)
        .map((item) => ({
          ...item,
          orderRound: ord.orderRound,
        }))
    );
  }, [activeTabBillQuery.data]);

  const qtyByFoodId = useMemo(() => {
    const map = new Map<string, number>();
    cart.forEach((line) => {
      map.set(line.food.id, (map.get(line.food.id) ?? 0) + line.quantity);
    });
    return map;
  }, [cart]);

  const cartPayloadItems = useMemo(
    () =>
      cart.map((line) => ({
        food_id: line.food.id,
        quantity: line.quantity,
        selections: line.selections.map((s) => ({
          group_id: s.group_id,
          choice_id: s.choice_id,
        })),
        addon_ids: line.addon_ids,
        note: line.note || undefined,
      })),
    [cart]
  );

  const deliveryAddressPayload = useMemo(
    () =>
      fulfilment === "delivery"
        ? {
            recipientName: customerName.trim() || t("pos.walkInDefault"),
            phone: customerPhone.trim() || undefined,
            city: "Phnom Penh",
            district: deliveryDistrict.trim() || "Phnom Penh",
            street: deliveryStreet.trim() || "Counter Delivery",
          }
        : undefined,
    [fulfilment, customerName, customerPhone, deliveryDistrict, deliveryStreet, t]
  );

  const quoteQuery = useQuery({
    queryKey: [
      "pos-quote",
      {
        items: cartPayloadItems,
        fulfilment,
        couponCode: appliedCoupon,
        address: deliveryAddressPayload,
      },
    ],
    queryFn: async () => {
      try {
        const res = await api.post<PosQuote>("/pos/orders/preview", {
          fulfilment,
          payment_method: "cash",
          coupon_code: appliedCoupon || undefined,
          address: deliveryAddressPayload,
          items: cartPayloadItems,
        });
        return res.data;
      } catch (err) {
        if (appliedCoupon) {
          const message = err instanceof Error ? err.message : t("common.errorTitle");
          setAppliedCoupon(null);
          setCouponFeedback({ kind: "error", message });
          const fallback = await api.post<PosQuote>("/pos/orders/preview", {
            fulfilment,
            payment_method: "cash",
            address: deliveryAddressPayload,
            items: cartPayloadItems,
          });
          return fallback.data;
        }
        throw err;
      }
    },
    enabled: enabled && cart.length > 0,
    retry: 0,
  });

  const applyCouponMutation = useMutation({
    mutationFn: async (codeToValidate: string) => {
      const subtotalValue = roundUsd(
        cart.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0)
      );
      const params = new URLSearchParams({
        code: codeToValidate,
        subtotal: String(subtotalValue),
        channel: "pos",
        fulfilment,
      });
      return api.get<CouponValidationResult>(`/coupons/validate?${params.toString()}`);
    },
    onSuccess: (res) => {
      setAppliedCoupon(res.data.code);
      setCouponInput(res.data.code);
      setCouponFeedback({
        kind: "success",
        message: `${t("pos.couponApplied")}: ${res.data.code} (−${formatUsd(res.data.estimatedDiscount)})`,
      });
      setSubmitGuardError(null);
    },
    onError: (err) => {
      setAppliedCoupon(null);
      setCouponFeedback({
        kind: "error",
        message: err instanceof Error ? err.message : t("common.errorTitle"),
      });
    },
  });

  function resetCurrentCart() {
    setCart([]);
    setCustomerName("");
    setCustomerPhone("");
    setDeliveryStreet("");
    setCouponInput("");
    setAppliedCoupon(null);
    setCouponFeedback(null);
    setNotes("");
    setStockOverride(false);
    setStockOverrideReason("");
    setSubmitGuardError(null);
  }

  const createSaleMutation = useMutation({
    mutationFn: async (checkout: CheckoutConfirmPayload | null) => {
      const idempotencyKey = `pos-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
      const isDineIn = fulfilment === "dine_in";
      const method: PaymentMethod = checkout?.paymentMethod ?? "cash";

      const createdRes = await api.post<AdminOrder>("/pos/orders", {
        idempotency_key: idempotencyKey,
        fulfilment,
        dining_table_id: isDineIn && selectedTableId ? Number(selectedTableId) : undefined,
        guest_count:
          isDineIn && chosenTable?.status === "AVAILABLE"
            ? Math.max(1, Number(guestCount) || 2)
            : undefined,
        payment_method: method,
        customer_name: customerName.trim() || undefined,
        customer_phone: customerPhone.trim() || undefined,
        coupon_code: appliedCoupon || undefined,
        special_instructions: notes.trim() || undefined,
        address: deliveryAddressPayload,
        paid_amount: !isDineIn && method === "cash" ? checkout?.paidAmountUsd : undefined,
        cash_shift_id: activeShift?.id,
        complete_immediately:
          !isDineIn && method === "cash" && Boolean(checkout?.completeNow && checkout?.paidAmountUsd),
        stock_override: stockOverride || undefined,
        stock_override_reason: stockOverride ? stockOverrideReason.trim() || undefined : undefined,
        items: cartPayloadItems,
      });

      let finalOrder = createdRes.data;

      if (!isDineIn && method !== "cash" && checkout?.confirmDigitalPaid) {
        const payRes = await api.patch<AdminOrder>(`/pos/orders/${finalOrder.id}/payment`, {
          payment_status: "PAID",
          paid_amount: finalOrder.summary.total,
          payment_reference: checkout.digitalReference || undefined,
        });
        finalOrder = payRes.data;

        if (checkout.completeNow) {
          const statusRes = await api.patch<AdminOrder>(`/pos/orders/${finalOrder.id}/status`, {
            status: "DELIVERED",
          });
          finalOrder = statusRes.data;
        }
      }

      return { order: finalOrder, isDineIn };
    },
    onSuccess: async ({ order, isDineIn }) => {
      setCheckoutOpen(false);
      resetCurrentCart();
      if (isDineIn) {
        setStatusBanner(
          `${t("pos.tabSentSuccess")} · ${order.tableNumber ?? order.number}`
        );
      } else {
        setStatusBanner(null);
        setReceiptTarget({ mode: "order", order });
      }
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["pos-recent-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
        queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
        queryClient.invalidateQueries({ queryKey: ["pos-active-tab-bill"] }),
        queryClient.invalidateQueries({ queryKey: ["waiter-overview"] }),
      ]);
    },
  });

  const settleUnpaidMutation = useMutation({
    mutationFn: async ({
      order,
      checkout,
    }: {
      order: AdminOrder;
      checkout: CheckoutConfirmPayload;
    }) => {
      const paidAmount =
        checkout.paymentMethod === "cash"
          ? (checkout.paidAmountUsd ?? order.summary.total)
          : order.summary.total;
      const payRes = await api.patch<AdminOrder>(`/pos/orders/${order.id}/payment`, {
        payment_method: checkout.paymentMethod,
        payment_status: "PAID",
        paid_amount: paidAmount,
        payment_reference: checkout.digitalReference || undefined,
      });
      let updated = payRes.data;
      if (checkout.completeNow && updated.status !== "DELIVERED") {
        const stRes = await api.patch<AdminOrder>(`/pos/orders/${order.id}/status`, {
          status: "DELIVERED",
        });
        updated = stRes.data;
      }
      return updated;
    },
    onSuccess: async (updated) => {
      setSettlingOrder(null);
      setReceiptTarget({ mode: "order", order: updated });
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["pos-recent-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const settleTabMutation = useMutation({
    mutationFn: async ({
      table,
      checkout,
    }: {
      table: DiningTableRecord;
      checkout: CheckoutConfirmPayload;
    }) => {
      const sess = table.currentSession;
      if (!sess) throw new Error("No active session");
      return settleTableSessionTab({
        sessionId: sess.id,
        outstandingBalance: sess.outstandingBalance,
        activeShiftId: activeShift?.id,
        checkout,
      });
    },
    onSuccess: async (bill) => {
      setSettlingTabTable(null);
      setReceiptTarget({ mode: "final", bill });
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
        queryClient.invalidateQueries({ queryKey: ["pos-recent-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["pos-active-tab-bill"] }),
      ]);
    },
  });

  async function handlePrintTablePreBill(sessionId: number) {
    setSubmitGuardError(null);
    try {
      const res = await api.get<DiningSessionBill>(`/admin/table-sessions/${sessionId}/bill`);
      setReceiptTarget({ mode: "preliminary", bill: res.data });
    } catch (err) {
      setSubmitGuardError(err instanceof Error ? err.message : t("common.errorTitle"));
    }
  }

  const shop = shopQuery.data;
  const foods = useMemo(() => shop?.foods ?? [], [shop?.foods]);
  const categories = shop?.menuCategories ?? [];
  const categoryCounts = useMemo(() => {
    const counts = new Map<string, number>();
    let availableTotal = 0;
    let popularTotal = 0;
    foods.forEach((f) => {
      if (!f.available) return;
      availableTotal += 1;
      if (f.popular) popularTotal += 1;
      counts.set(f.category, (counts.get(f.category) ?? 0) + 1);
    });
    return { counts, availableTotal, popularTotal };
  }, [foods]);
  const paymentMethods = shop?.paymentMethods?.length
    ? shop.paymentMethods
    : (["cash"] as PaymentMethod[]);
  const khrRate = quoteQuery.data?.exchangeRate ?? shop?.exchangeRate ?? 4100;

  const filteredFoods = useMemo(
    () =>
      foods.filter((f) => {
        if (!f.available) return false;
        if (selectedCategory === "__popular__" && !f.popular) return false;
        if (selectedCategory && selectedCategory !== "__popular__" && f.category !== selectedCategory) {
          return false;
        }
        if (searchQuery.trim()) {
          const q = searchQuery.trim().toLowerCase();
          return (
            f.name.toLowerCase().includes(q) ||
            (f.sku && f.sku.toLowerCase().includes(q)) ||
            f.category.toLowerCase().includes(q)
          );
        }
        return true;
      }),
    [foods, selectedCategory, searchQuery]
  );

  const visibleFoods = useMemo(
    () => filteredFoods.slice(0, visibleLimit),
    [filteredFoods, visibleLimit]
  );

  function decrementSimpleFood(foodId: string) {
    setCart((prev) => {
      const idx = prev.findIndex((line) => line.food.id === foodId);
      if (idx === -1) return prev;
      const target = prev[idx];
      if (target.quantity <= 1) {
        return prev.filter((_, i) => i !== idx);
      }
      return prev.map((line, i) =>
        i === idx ? { ...line, quantity: line.quantity - 1 } : line
      );
    });
  }

  function openOrAddFood(food: AdminFood) {
    setStatusBanner(null);
    if (food.optionGroups.length === 0 && food.addons.length === 0) {
      appendToCart(food, [], [], "");
      return;
    }
    const defaults: Record<string, string> = {};
    food.optionGroups.forEach((g) => {
      if (g.choices[0]) defaults[g.id] = g.choices[0].id;
    });
    setDraftSelections(defaults);
    setDraftAddons([]);
    setDraftNote("");
    setCustomizingFood(food);
  }

  function appendToCart(
    food: AdminFood,
    selections: CartLine["selections"],
    addonIds: string[],
    note: string
  ) {
    const base = food.discountPrice ?? food.price;
    const optDelta = selections.reduce((sum, s) => sum + s.priceDelta, 0);
    const chosenAddons = food.addons.filter((a) => addonIds.includes(a.id));
    const addonTotal = chosenAddons.reduce((sum, a) => sum + a.price, 0);
    const unitPrice = roundUsd(base + optDelta + addonTotal);

    const key = JSON.stringify({
      id: food.id,
      sel: selections.map((s) => `${s.group_id}:${s.choice_id}`).sort(),
      add: [...addonIds].sort(),
      note: note.trim(),
    });

    setCart((prev) => {
      const existing = prev.find((l) => l.key === key);
      if (existing) {
        return prev.map((l) => (l.key === key ? { ...l, quantity: l.quantity + 1 } : l));
      }
      return [
        ...prev,
        {
          key,
          food,
          quantity: 1,
          selections,
          addon_ids: addonIds,
          addonNames: chosenAddons.map((a) => a.name),
          unitPrice,
          note: note.trim(),
        },
      ];
    });
  }

  function confirmCustomization() {
    if (!customizingFood) return;
    const selections: CartLine["selections"] = [];
    for (const group of customizingFood.optionGroups) {
      const choiceId = draftSelections[group.id];
      const choice = group.choices.find((c) => c.id === choiceId);
      if (group.required !== false && !choice) return;
      if (choice) {
        selections.push({
          group_id: group.id,
          groupName: group.name,
          choice_id: choice.id,
          choiceName: choice.name,
          priceDelta: choice.priceDelta,
        });
      }
    }
    appendToCart(customizingFood, selections, draftAddons, draftNote);
    setCustomizingFood(null);
  }

  function adjustQty(key: string, delta: number) {
    setCart((prev) =>
      prev
        .map((line) => (line.key === key ? { ...line, quantity: line.quantity + delta } : line))
        .filter((line) => line.quantity > 0)
    );
  }

  function updateLineNote(key: string, nextNote: string) {
    setCart((prev) => prev.map((line) => (line.key === key ? { ...line, note: nextNote } : line)));
  }

  function removeCoupon() {
    setAppliedCoupon(null);
    setCouponInput("");
    setCouponFeedback(null);
    setSubmitGuardError(null);
  }

  function handleApplyCoupon() {
    const trimmed = couponInput.trim().toUpperCase();
    if (!trimmed) {
      removeCoupon();
      return;
    }
    applyCouponMutation.mutate(trimmed);
  }

  function handleHoldCurrentOrder() {
    if (cart.length === 0) return;
    const entry: HeldPosOrder = {
      id: `hold-${Date.now()}`,
      createdAt: new Date().toISOString(),
      fulfilment,
      selectedTableId,
      guestCount,
      customerName,
      customerPhone,
      deliveryStreet,
      deliveryDistrict,
      notes,
      appliedCoupon,
      cart,
    };
    heldOrdersStore.set((prev) => [entry, ...prev]);
    resetCurrentCart();
  }

  function handleResumeHeldOrder(held: HeldPosOrder) {
    setFulfilment(held.fulfilment);
    setSelectedTableId(held.selectedTableId);
    setGuestCount(held.guestCount);
    setCustomerName(held.customerName);
    setCustomerPhone(held.customerPhone);
    setDeliveryStreet(held.deliveryStreet);
    setDeliveryDistrict(held.deliveryDistrict);
    setNotes(held.notes);
    setAppliedCoupon(held.appliedCoupon);
    setCouponInput(held.appliedCoupon ?? "");
    setCart(held.cart);
    setShowCustomerFields(Boolean(held.customerName || held.customerPhone));
    setShowCouponField(Boolean(held.appliedCoupon));
    setShowNotesField(Boolean(held.notes));
    heldOrdersStore.set((prev) => prev.filter((item) => item.id !== held.id));
  }

  const localSubtotal = roundUsd(
    cart.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0)
  );
  const quoteSummary = quoteQuery.data?.summary;
  const displaySubtotal = quoteSummary?.subtotal ?? localSubtotal;
  const displayDiscount = quoteSummary?.discount ?? 0;
  const displayDeliveryFee = quoteSummary?.deliveryFee ?? 0;
  const displayServiceFee = quoteSummary?.serviceFee ?? 0;
  const estimatedTotal = quoteSummary?.total ?? localSubtotal;

  function validateBeforeAction(): boolean {
    setSubmitGuardError(null);
    if (fulfilment === "dine_in" && !selectedTableId) {
      setSubmitGuardError(t("pos.noTableSelected"));
      return false;
    }
    if (couponInput.trim() !== "" && couponInput.trim().toUpperCase() !== (appliedCoupon ?? "")) {
      setSubmitGuardError(t("pos.couponUnappliedWarning"));
      return false;
    }
    return true;
  }

  function handlePrimarySubmit() {
    if (!validateBeforeAction()) return;
    if (fulfilment === "dine_in") {
      createSaleMutation.mutate(null);
      return;
    }
    setCheckoutOpen(true);
  }

  const missingRequiredDraft = customizingFood
    ? customizingFood.optionGroups.some(
        (g) => g.required !== false && !g.choices.some((c) => c.id === draftSelections[g.id])
      )
    : false;

  const canStockOverride =
    session.user?.role === "admin" ||
    session.user?.role === "restaurant_owner" ||
    session.user?.staffRole === "manager" ||
    Boolean(session.user?.permissions?.includes("inventory.override"));

  return (
    <AdminShell title={t("pos.title")} subtitle={t("pos.subtitle")} compactLayout>
      {shopQuery.isLoading ? (
        <LoadingSkeleton rows={5} />
      ) : shopQuery.isError ? (
        <ErrorState message={shopQuery.error?.message} onRetry={() => void shopQuery.refetch()} />
      ) : shop && !shop.posEnabled ? (
        <EmptyState title={`${t("pos.disabledTitle")} — ${t("pos.disabledDesc")}`} />
      ) : (
        <div className="flex flex-col gap-3 lg:min-h-0 lg:flex-1">
          {/* Top POS Command Bar */}
          <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-[var(--radius)] border border-border bg-card px-3.5 py-2 text-xs">
            <div className="flex flex-wrap items-center gap-2">
              <Wallet className="h-4 w-4 text-primary" aria-hidden />
              {activeShift ? (
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-semibold text-foreground">
                    <span className="font-mono text-primary">{activeShift.shiftNumber}</span> ·{" "}
                    {formatUsd(activeShift.metrics.expectedCashUsd)}
                  </span>
                  <button
                    type="button"
                    onClick={() => setCloseShiftModalOpen(true)}
                    className="cursor-pointer font-bold text-primary hover:underline"
                  >
                    {t("shifts.closeShift")}
                  </button>
                </div>
              ) : (
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-semibold text-warning">{t("shifts.noActiveShift")}</span>
                  <Button type="button" size="sm" onClick={() => setShiftModalOpen(true)}>
                    {t("shifts.openShift")}
                  </Button>
                </div>
              )}
            </div>

            <div className="flex flex-wrap items-center gap-1.5">
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setHeldModalOpen(true)}
              >
                <PauseCircle className="h-3.5 w-3.5 text-warning" aria-hidden />
                <span>
                  {t("pos.heldOrders")} ({heldOrders.length})
                </span>
              </Button>

              {shop?.dineInEnabled !== false && (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => setOpenTabsModalOpen(true)}
                >
                  <Utensils className="h-3.5 w-3.5 text-primary" aria-hidden />
                  <span>
                    {t("pos.openTabs")} ({openTabsCount})
                  </span>
                </Button>
              )}

              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setRecentHistoryOpen(true)}
              >
                <ReceiptText className="h-3.5 w-3.5 text-primary" aria-hidden />
                <span>
                  {t("pos.recentHistoryBtn")} ({recentPosQuery.data?.length ?? 0})
                </span>
              </Button>

              <RefreshButton />
            </div>
          </div>

          {statusBanner && (
            <div
              role="status"
              className="flex shrink-0 items-center justify-between rounded-sm border border-success/30 bg-success/10 px-4 py-1.5 text-xs font-semibold text-success"
            >
              <span className="flex items-center gap-1.5">
                <CheckCircle2 className="h-4 w-4" aria-hidden />
                {statusBanner}
              </span>
              <button
                type="button"
                onClick={() => setStatusBanner(null)}
                className="cursor-pointer opacity-70 hover:opacity-100"
              >
                <X className="h-3.5 w-3.5" aria-hidden />
              </button>
            </div>
          )}

          {/* Main 2-Zone Touch POS (Viewport-Locked Independent Scroll) */}
          <div className="grid gap-4 lg:min-h-0 lg:flex-1 lg:grid-cols-[1fr_410px]">
            {/* Left: Menu Catalog */}
            <div className="flex flex-col gap-3 lg:min-h-0">
              <div className="flex shrink-0 flex-col gap-2 rounded-[var(--radius)] border border-border bg-card p-3">
                <div className="relative">
                  <Search
                    className="pointer-events-none absolute left-2.5 top-2.5 h-3.5 w-3.5 text-muted"
                    aria-hidden
                  />
                  <input
                    ref={searchInputRef}
                    value={searchQuery}
                    onChange={(e) => {
                      setSearchQuery(e.target.value);
                      setVisibleLimit(POS_INITIAL_ITEMS);
                    }}
                    onKeyDown={(e) => {
                      if (e.key === "Enter" && searchQuery.trim() && filteredFoods.length === 1) {
                        e.preventDefault();
                        openOrAddFood(filteredFoods[0]);
                        setSearchQuery("");
                        setVisibleLimit(POS_INITIAL_ITEMS);
                      } else if (e.key === "Escape" && searchQuery) {
                        e.preventDefault();
                        setSearchQuery("");
                        setVisibleLimit(POS_INITIAL_ITEMS);
                      }
                    }}
                    placeholder={t("pos.searchPlaceholder")}
                    className="h-8 w-full rounded-sm border border-border bg-background pl-8 pr-7 text-xs outline-none focus:border-primary"
                  />
                  {searchQuery && (
                    <button
                      type="button"
                      onClick={() => {
                        setSearchQuery("");
                        setVisibleLimit(POS_INITIAL_ITEMS);
                        searchInputRef.current?.focus();
                      }}
                      aria-label={t("common.clearFilters")}
                      className="absolute right-2 top-2 cursor-pointer text-muted hover:text-foreground"
                    >
                      <X className="h-3.5 w-3.5" aria-hidden />
                    </button>
                  )}
                </div>

                {/* Smart Tabs: All, ★ Popular, Categories */}
                <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                  <button
                    type="button"
                    onClick={() => {
                      setSelectedCategory("");
                      setVisibleLimit(POS_INITIAL_ITEMS);
                    }}
                    className={cn(
                      "shrink-0 cursor-pointer rounded-sm px-2.5 py-1.5 text-xs font-semibold transition-colors",
                      selectedCategory === ""
                        ? "bg-primary text-white"
                        : "bg-background text-muted hover:text-foreground"
                    )}
                  >
                    {t("common.all")} ({categoryCounts.availableTotal})
                  </button>

                  {categoryCounts.popularTotal > 0 && (
                    <button
                      type="button"
                      onClick={() => {
                        setSelectedCategory("__popular__");
                        setVisibleLimit(POS_INITIAL_ITEMS);
                      }}
                      className={cn(
                        "inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-sm px-2.5 py-1.5 text-xs font-semibold transition-colors",
                        selectedCategory === "__popular__"
                          ? "bg-primary text-white"
                          : "bg-background text-muted hover:text-foreground"
                      )}
                    >
                      <Star className="h-3 w-3" aria-hidden />
                      {t("pos.featuredPopular")} ({categoryCounts.popularTotal})
                    </button>
                  )}

                  {categories.map((cat) => (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => {
                        setSelectedCategory(cat);
                        setVisibleLimit(POS_INITIAL_ITEMS);
                      }}
                      className={cn(
                        "shrink-0 cursor-pointer rounded-sm px-2.5 py-1.5 text-xs font-semibold transition-colors",
                        selectedCategory === cat
                          ? "bg-primary text-white"
                          : "bg-background text-muted hover:text-foreground"
                      )}
                    >
                      {cat} ({categoryCounts.counts.get(cat) ?? 0})
                    </button>
                  ))}
                </div>
              </div>

              <div className="lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pr-1">
                {filteredFoods.length === 0 ? (
                  <EmptyState title={t("foods.empty")} />
                ) : (
                  <div className="space-y-3 pb-2">
                    <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
                      {visibleFoods.map((food) => {
                        const img = resolveMediaUrl(food.imageUrl, API_BASE_URL);
                        const effectivePrice = food.discountPrice ?? food.price;
                        const inCartQty = qtyByFoodId.get(food.id) ?? 0;
                        const hasOptions = food.optionGroups.length > 0 || food.addons.length > 0;

                        return (
                          <div
                            key={food.id}
                            className={cn(
                              "group relative rounded-[var(--radius)] border bg-card transition-colors hover:border-primary",
                              inCartQty > 0 ? "border-primary/60 bg-primary-soft/20" : "border-border"
                            )}
                          >
                            <button
                              type="button"
                              onClick={() => openOrAddFood(food)}
                              className="flex w-full cursor-pointer items-center gap-3 p-2.5 text-left"
                            >
                              {img ? (
                                // eslint-disable-next-line @next/next/no-img-element
                                <img
                                  src={img}
                                  alt={food.name}
                                  className="h-14 w-14 shrink-0 rounded-sm border border-border object-cover"
                                />
                              ) : (
                                <div className="grid h-14 w-14 shrink-0 place-items-center rounded-sm bg-primary-soft text-xl">
                                  {food.emoji ?? "🍲"}
                                </div>
                              )}

                              <div className="min-w-0 flex-1 pr-4">
                                <p className="line-clamp-2 text-xs font-bold text-foreground group-hover:text-primary sm:text-sm">
                                  {food.name}
                                </p>
                                <div className="mt-1.5 flex items-baseline gap-1.5">
                                  <span className="text-sm font-bold text-primary">
                                    {formatUsd(effectivePrice)}
                                  </span>
                                  {food.discountPrice !== null && (
                                    <span className="text-[11px] text-muted line-through">
                                      {formatUsd(food.price)}
                                    </span>
                                  )}
                                  {food.isCombo && (
                                    <span className="rounded-xs bg-warning/15 px-1.5 py-0.5 text-[10px] font-bold text-warning">
                                      {t("pos.comboBadge")}
                                    </span>
                                  )}
                                </div>
                              </div>
                            </button>

                            {inCartQty > 0 && (
                              <div className="absolute -right-1.5 -top-1.5 flex items-center gap-0.5 rounded-full bg-primary px-1 py-0.5 text-[11px] font-extrabold text-white shadow-xs">
                                {!hasOptions && (
                                  <button
                                    type="button"
                                    onClick={() => decrementSimpleFood(food.id)}
                                    aria-label={t("common.delete")}
                                    className="grid h-4 w-4 cursor-pointer place-items-center rounded-full hover:bg-white/20"
                                  >
                                    <Minus className="h-2.5 w-2.5" aria-hidden />
                                  </button>
                                )}
                                <span className="px-1">×{inCartQty}</span>
                              </div>
                            )}
                          </div>
                        );
                      })}
                    </div>

                    {filteredFoods.length > visibleLimit && (
                      <div className="flex justify-center pt-1">
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => setVisibleLimit((prev) => prev + POS_INITIAL_ITEMS)}
                        >
                          {t("pos.showMoreItems").replace(
                            "{count}",
                            String(filteredFoods.length - visibleLimit)
                          )}
                        </Button>
                      </div>
                    )}
                  </div>
                )}
              </div>
            </div>

            {/* Right: Sticky Cart & Action Footer */}
            <aside className="flex flex-col rounded-[var(--radius)] border border-border bg-card p-3.5 lg:min-h-0">
              {/* Top Strip: Cart Header + Service Type */}
              <div className="shrink-0 space-y-2.5 border-b border-border pb-3">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <ShoppingBag className="h-4 w-4 text-primary" aria-hidden />
                    <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                      {t("pos.cartTitle")}
                    </h2>
                  </div>
                  {cart.length > 0 && (
                    <button
                      type="button"
                      onClick={() => setConfirmClearCartOpen(true)}
                      className="cursor-pointer text-xs font-semibold text-error hover:underline"
                      aria-label={t("common.delete")}
                    >
                      <Trash2 className="h-3.5 w-3.5" aria-hidden />
                    </button>
                  )}
                </div>

                <div
                  className={cn(
                    "grid gap-1.5",
                    shop?.dineInEnabled !== false ? "grid-cols-3" : "grid-cols-2"
                  )}
                >
                  {(
                    [
                      { id: "pickup" as const, label: t("pos.counterPickup"), Icon: ShoppingBag },
                      ...(shop?.dineInEnabled !== false
                        ? [{ id: "dine_in" as const, label: t("pos.dineInOption"), Icon: Utensils }]
                        : []),
                      { id: "delivery" as const, label: t("pos.deliveryOption"), Icon: Truck },
                    ]
                  ).map((opt) => (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={() => {
                        setFulfilment(opt.id);
                        setSubmitGuardError(null);
                        if (opt.id === "dine_in" && !selectedTableId && selectableTables.length > 0) {
                          setTablePickerOpen(true);
                        }
                      }}
                      className={cn(
                        "inline-flex cursor-pointer items-center justify-center gap-1 rounded-sm border px-2 py-1.5 text-[11px] font-semibold transition-colors",
                        fulfilment === opt.id
                          ? "border-primary bg-primary text-white"
                          : "border-border bg-background text-muted hover:text-foreground"
                      )}
                    >
                      <opt.Icon className="h-3 w-3 shrink-0" aria-hidden />
                      <span className="truncate">{opt.label}</span>
                    </button>
                  ))}
                </div>

                {fulfilment === "dine_in" && (
                  <div className="space-y-2 rounded-sm border border-primary/25 bg-primary-soft/35 p-2 text-xs">
                    <div className="flex items-center justify-between gap-2">
                      {chosenTable ? (
                        <div className="min-w-0">
                          <div className="flex items-center gap-1.5">
                            <span className="font-extrabold text-foreground">
                              {chosenTable.tableNumber}
                            </span>
                            <StatusBadge
                              value={chosenTable.status}
                              label={t(tableStatusLabelKey(chosenTable.status))}
                            />
                          </div>
                          {chosenTable.floorName && (
                            <p className="truncate text-[10px] text-muted">
                              {locale === "km" && chosenTable.floorNameKm
                                ? chosenTable.floorNameKm
                                : chosenTable.floorName}
                            </p>
                          )}
                        </div>
                      ) : (
                        <span className="text-[11px] font-semibold text-muted">
                          {t("pos.selectTablePrompt")}
                        </span>
                      )}

                      <Button
                        type="button"
                        size="sm"
                        variant={chosenTable ? "outline" : "default"}
                        onClick={() => setTablePickerOpen(true)}
                      >
                        {t("pos.changeTableBtn")}
                      </Button>
                    </div>

                    {chosenTable?.status === "AVAILABLE" && (
                      <div className="flex items-center justify-between gap-2 border-t border-border/50 pt-1.5">
                        <span className="text-[11px] text-muted">{t("sessions.guestCount")}</span>
                        <input
                          type="number"
                          min={1}
                          max={100}
                          value={guestCount}
                          onChange={(e) => setGuestCount(e.target.value)}
                          aria-label={t("sessions.guestCount")}
                          className="h-7 w-16 rounded-sm border border-border bg-card px-2 text-xs outline-none focus:border-primary"
                        />
                      </div>
                    )}

                    {chosenTable?.currentSession && (
                      <div className="space-y-1.5 rounded-sm border border-primary/25 bg-card p-2">
                        <div className="flex items-center justify-between gap-2 text-[11px]">
                          <span className="font-bold text-primary">
                            {chosenTable.tableNumber} · {chosenTable.currentSession.sessionNumber}
                          </span>
                          <span className="font-extrabold text-foreground">
                            {formatUsd(chosenTable.currentSession.outstandingBalance)}
                          </span>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => void handlePrintTablePreBill(chosenTable.currentSession!.id)}
                          >
                            <Printer className="h-3 w-3" aria-hidden />
                            {t("pos.preBillBtn")}
                          </Button>
                          <Button
                            type="button"
                            size="sm"
                            onClick={() => setSettlingTabTable(chosenTable)}
                          >
                            <Wallet className="h-3 w-3" aria-hidden />
                            {t("pos.settleTabBtn")}
                          </Button>
                        </div>
                        {cart.length === 0 && (
                          <p className="text-[10px] text-muted">{t("pos.activeTabHint")}</p>
                        )}
                      </div>
                    )}
                  </div>
                )}

                {fulfilment === "delivery" && (
                  <div className="grid grid-cols-2 gap-1.5 text-xs">
                    <input
                      placeholder={t("pos.customerName")}
                      value={customerName}
                      onChange={(e) => setCustomerName(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                    <input
                      placeholder={t("pos.customerPhone")}
                      value={customerPhone}
                      onChange={(e) => setCustomerPhone(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                    <input
                      placeholder={t("pos.deliveryStreet")}
                      value={deliveryStreet}
                      onChange={(e) => setDeliveryStreet(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                    <input
                      placeholder={t("pos.deliveryDistrict")}
                      value={deliveryDistrict}
                      onChange={(e) => setDeliveryDistrict(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                  </div>
                )}

                {/* Compact Optional Field Toggles */}
                <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                  {fulfilment !== "delivery" && (
                    <button
                      type="button"
                      onClick={() => setShowCustomerFields((v) => !v)}
                      className={cn(
                        "inline-flex cursor-pointer items-center gap-1 rounded-sm border px-2 py-1 font-semibold",
                        showCustomerFields || customerName || customerPhone
                          ? "border-primary/40 bg-primary-soft/40 text-primary"
                          : "border-border bg-background text-muted hover:text-foreground"
                      )}
                    >
                      <User className="h-3 w-3" aria-hidden />
                      {t("pos.customerOptionalToggle")}
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() => setShowCouponField((v) => !v)}
                    className={cn(
                      "inline-flex cursor-pointer items-center gap-1 rounded-sm border px-2 py-1 font-semibold",
                      showCouponField || appliedCoupon
                        ? "border-primary/40 bg-primary-soft/40 text-primary"
                        : "border-border bg-background text-muted hover:text-foreground"
                    )}
                  >
                    <Tag className="h-3 w-3" aria-hidden />
                    {appliedCoupon ?? t("pos.couponOptionalToggle")}
                  </button>

                  <button
                    type="button"
                    onClick={() => setShowNotesField((v) => !v)}
                    className={cn(
                      "inline-flex cursor-pointer items-center gap-1 rounded-sm border px-2 py-1 font-semibold",
                      showNotesField || notes
                        ? "border-primary/40 bg-primary-soft/40 text-primary"
                        : "border-border bg-background text-muted hover:text-foreground"
                    )}
                  >
                    {t("pos.notesOptionalToggle")}
                  </button>

                  {canStockOverride && (
                    <button
                      type="button"
                      onClick={() => setShowStockOptions((v) => !v)}
                      title={t("pos.stockOverrideToggle")}
                      aria-label={t("pos.stockOverrideToggle")}
                      className={cn(
                        "ml-auto inline-flex cursor-pointer items-center rounded-sm border px-2 py-1 font-semibold",
                        showStockOptions || stockOverride
                          ? "border-warning/50 bg-warning/10 text-warning"
                          : "border-border bg-background text-muted hover:text-foreground"
                      )}
                    >
                      <MoreHorizontal className="h-3.5 w-3.5" aria-hidden />
                    </button>
                  )}
                </div>

                {showCustomerFields && fulfilment !== "delivery" && (
                  <div className="grid grid-cols-2 gap-1.5 text-xs">
                    <input
                      placeholder={t("pos.customerName")}
                      value={customerName}
                      onChange={(e) => setCustomerName(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                    <input
                      placeholder={t("pos.customerPhone")}
                      value={customerPhone}
                      onChange={(e) => setCustomerPhone(e.target.value)}
                      className="h-8 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                  </div>
                )}

                {showCouponField && (
                  <div className="space-y-1 text-xs">
                    <div className="flex gap-1.5">
                      <input
                        placeholder={t("pos.couponPlaceholder")}
                        value={couponInput}
                        onChange={(e) => {
                          setCouponInput(e.target.value.toUpperCase());
                          setSubmitGuardError(null);
                        }}
                        className="h-8 flex-1 rounded-sm border border-border bg-background px-2.5 font-mono uppercase outline-none focus:border-primary"
                      />
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={
                          cart.length === 0 || !couponInput.trim() || applyCouponMutation.isPending
                        }
                        onClick={handleApplyCoupon}
                      >
                        {t("pos.applyCoupon")}
                      </Button>
                      {appliedCoupon && (
                        <Button
                          type="button"
                          size="sm"
                          variant="ghost"
                          onClick={removeCoupon}
                          aria-label={t("pos.removeCoupon")}
                          className="px-2 text-error"
                        >
                          <X className="h-3.5 w-3.5" aria-hidden />
                        </Button>
                      )}
                    </div>
                    {couponFeedback && (
                      <p
                        role="status"
                        className={cn(
                          "text-[11px] font-medium",
                          couponFeedback.kind === "success" ? "text-success" : "text-error"
                        )}
                      >
                        {couponFeedback.message}
                      </p>
                    )}
                  </div>
                )}

                {showNotesField && (
                  <input
                    placeholder={t("pos.notesPlaceholder")}
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    className="h-8 w-full rounded-sm border border-border bg-background px-2.5 text-xs outline-none focus:border-primary"
                  />
                )}

                {canStockOverride && showStockOptions && (
                  <div className="space-y-1.5 rounded-sm border border-warning/30 bg-warning/5 p-2">
                    <label className="flex cursor-pointer items-center gap-2 text-[11px] font-medium text-foreground">
                      <input
                        type="checkbox"
                        checked={stockOverride}
                        onChange={(e) => {
                          setStockOverride(e.target.checked);
                          setSubmitGuardError(null);
                        }}
                        className="h-3.5 w-3.5 accent-[var(--primary)]"
                      />
                      <span>{t("pos.stockOverride")}</span>
                    </label>
                    {stockOverride && (
                      <input
                        placeholder={t("pos.stockOverrideReason")}
                        value={stockOverrideReason}
                        onChange={(e) => setStockOverrideReason(e.target.value)}
                        className="h-8 w-full rounded-sm border border-border bg-card px-2.5 text-xs outline-none focus:border-primary"
                      />
                    )}
                  </div>
                )}
              </div>

              {/* Middle: Scrollable Cart Lines (plus readonly previous rounds for active Dine-In tab) */}
              <div className="my-2.5 min-h-0 flex-1 space-y-2 overflow-y-auto pr-0.5">
                {fulfilment === "dine_in" && chosenTable?.currentSession && activeTabItems.length > 0 && (
                  <div className="space-y-1.5 rounded-sm border border-border/80 bg-background/50 p-2.5 text-xs">
                    <div className="flex items-center justify-between text-[11px] font-bold text-muted">
                      <span>
                        {t("pos.existingTabItems")} ({activeTabItems.length})
                      </span>
                      <span className="text-foreground">
                        {formatUsd(chosenTable.currentSession.outstandingBalance)}
                      </span>
                    </div>
                    <div className="max-h-32 space-y-1 overflow-y-auto pr-0.5">
                      {activeTabItems.map((item) => (
                        <div
                          key={item.id}
                          className="flex items-start justify-between gap-2 text-[11px] text-muted"
                        >
                          <div className="min-w-0">
                            <span className="font-semibold text-foreground/85">
                              {item.quantity}× {item.foodName}
                            </span>
                            {(item.selections.length > 0 || item.addons.length > 0 || item.note) && (
                              <span className="block truncate text-[10px]">
                                {[
                                  ...item.selections.map((s) => s.choiceName),
                                  ...item.addons.map((a) => `+ ${a.name}`),
                                  item.note,
                                ]
                                  .filter(Boolean)
                                  .join(" · ")}
                              </span>
                            )}
                          </div>
                          <span className="shrink-0 font-semibold text-foreground/85">
                            {formatUsd(item.lineTotal)}
                          </span>
                        </div>
                      ))}
                    </div>
                    {cart.length > 0 && (
                      <div className="border-t border-dashed border-border pt-1.5 text-[10px] font-bold uppercase tracking-wide text-primary">
                        {t("pos.newRoundDivider")}
                      </div>
                    )}
                  </div>
                )}

                {cart.length === 0 ? (
                  <p className="py-8 text-center text-xs text-muted">
                    {fulfilment === "dine_in" && chosenTable?.currentSession && activeTabItems.length > 0
                      ? t("pos.activeTabHint")
                      : t("pos.cartEmpty")}
                  </p>
                ) : (
                  cart.map((line) => (
                    <div
                      key={line.key}
                      className="rounded-sm border border-border bg-background/70 p-2.5 text-xs"
                    >
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <p className="font-bold text-foreground">{line.food.name}</p>
                          {(line.selections.length > 0 || line.addonNames.length > 0 || line.note) && (
                            <p className="mt-0.5 text-[11px] text-muted">
                              {[
                                ...line.selections.map((s) => s.choiceName),
                                ...line.addonNames.map((n) => `+ ${n}`),
                                line.note,
                              ]
                                .filter(Boolean)
                                .join(" · ")}
                            </p>
                          )}
                        </div>
                        <span className="shrink-0 font-bold text-foreground">
                          {formatUsd(line.unitPrice * line.quantity)}
                        </span>
                      </div>
                      <div className="mt-2 flex items-center justify-between gap-2">
                        <div className="flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => adjustQty(line.key, -1)}
                            className="grid h-7 w-7 cursor-pointer place-items-center rounded-sm border border-border bg-card"
                          >
                            <Minus className="h-3.5 w-3.5" aria-hidden />
                          </button>
                          <span className="w-6 text-center font-bold">{line.quantity}</span>
                          <button
                            type="button"
                            onClick={() => adjustQty(line.key, 1)}
                            className="grid h-7 w-7 cursor-pointer place-items-center rounded-sm border border-border bg-card"
                          >
                            <Plus className="h-3.5 w-3.5" aria-hidden />
                          </button>
                        </div>

                        {editingNoteKey === line.key || line.note ? (
                          <input
                            type="text"
                            autoFocus={editingNoteKey === line.key}
                            value={line.note}
                            onChange={(e) => updateLineNote(line.key, e.target.value)}
                            onBlur={() => {
                              if (!line.note) setEditingNoteKey(null);
                            }}
                            placeholder={t("pos.itemNotePlaceholder")}
                            className="h-7 min-w-[110px] flex-1 rounded-sm border border-border bg-card px-2 text-[11px] outline-none focus:border-primary"
                          />
                        ) : (
                          <button
                            type="button"
                            onClick={() => setEditingNoteKey(line.key)}
                            className="inline-flex cursor-pointer items-center gap-1 rounded-sm border border-border bg-card px-2 py-1 text-[10px] font-semibold text-muted hover:text-foreground"
                          >
                            <Pencil className="h-2.5 w-2.5" aria-hidden />
                            {t("pos.itemAddNote")}
                          </button>
                        )}
                      </div>
                    </div>
                  ))
                )}
              </div>

              {/* Sticky Bottom Footer: Totals + Hold + Primary Action */}
              <div className="shrink-0 space-y-2.5 border-t border-border pt-3 text-xs">
                <div className="space-y-1 rounded-sm bg-background p-2.5">
                  <div className="flex justify-between text-muted">
                    <span>{t("orders.subtotal")}</span>
                    <span>{formatUsd(displaySubtotal)}</span>
                  </div>
                  {displayDiscount > 0 && (
                    <div className="flex justify-between text-success">
                      <span>
                        {t("orders.discount")}
                        {appliedCoupon ? ` (${appliedCoupon})` : ""}
                      </span>
                      <span>−{formatUsd(displayDiscount)}</span>
                    </div>
                  )}
                  {displayDeliveryFee > 0 && (
                    <div className="flex justify-between text-muted">
                      <span>{t("orders.deliveryFee")}</span>
                      <span>{formatUsd(displayDeliveryFee)}</span>
                    </div>
                  )}
                  {displayServiceFee > 0 && (
                    <div className="flex justify-between text-muted">
                      <span>{t("orders.serviceFee")}</span>
                      <span>{formatUsd(displayServiceFee)}</span>
                    </div>
                  )}
                  <div className="flex items-baseline justify-between border-t border-border pt-1.5 text-sm font-bold text-foreground">
                    <span>{t("orders.colTotal")}</span>
                    <span className="text-right">
                      {quoteQuery.isFetching
                        ? t("pos.syncingQuote")
                        : `${formatUsd(estimatedTotal)} · ${formatKhr(estimatedTotal, khrRate)}`}
                    </span>
                  </div>
                </div>

                {(submitGuardError || createSaleMutation.isError) && (
                  <p role="alert" className="flex items-start gap-1.5 text-xs font-medium text-error">
                    <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>
                      {submitGuardError ??
                        (createSaleMutation.error instanceof Error
                          ? createSaleMutation.error.message
                          : t("common.errorTitle"))}
                    </span>
                  </p>
                )}

                <div className="flex gap-2">
                  <Button
                    type="button"
                    variant="outline"
                    disabled={cart.length === 0 || createSaleMutation.isPending}
                    onClick={handleHoldCurrentOrder}
                    className="h-11 shrink-0"
                  >
                    <PauseCircle className="h-4 w-4" aria-hidden />
                    <span>{t("pos.holdOrder")}</span>
                  </Button>

                  <Button
                    type="button"
                    disabled={cart.length === 0 || createSaleMutation.isPending || quoteQuery.isFetching}
                    onClick={handlePrimarySubmit}
                    className="h-11 flex-1 text-sm font-bold"
                  >
                    {fulfilment === "dine_in" ? (
                      <>
                        <ChefHat className="h-4 w-4" aria-hidden />
                        <span>
                          {createSaleMutation.isPending
                            ? t("common.saving")
                            : t("waiter.sendToKitchen")}
                        </span>
                      </>
                    ) : (
                      <span>
                        {createSaleMutation.isPending
                          ? t("common.saving")
                          : `${t("pos.chargeBtn")} · ${formatUsd(estimatedTotal)}`}
                      </span>
                    )}
                  </Button>
                </div>
              </div>
            </aside>
          </div>
        </div>
      )}

      {/* Customize Options Modal */}
      <Modal
        open={Boolean(customizingFood)}
        onClose={() => setCustomizingFood(null)}
        title={customizingFood?.name ?? t("pos.selectOptions")}
        size="md"
      >
        {customizingFood && (
          <div className="space-y-4">
            {customizingFood.optionGroups.map((group) => (
              <div key={group.id} className="space-y-2">
                <div className="flex items-center justify-between">
                  <p className="text-xs font-bold uppercase text-muted">{group.name}</p>
                  {group.required !== false && (
                    <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[10px] font-semibold text-primary">
                      {t("pos.requiredOption")}
                    </span>
                  )}
                </div>
                <div className="flex flex-wrap gap-2">
                  {group.choices.map((choice) => {
                    const selected = draftSelections[group.id] === choice.id;
                    return (
                      <button
                        key={choice.id}
                        type="button"
                        onClick={() =>
                          setDraftSelections((prev) => ({
                            ...prev,
                            [group.id]: choice.id,
                          }))
                        }
                        className={cn(
                          "cursor-pointer rounded-sm border px-3 py-2 text-xs font-semibold transition-colors",
                          selected
                            ? "border-primary bg-primary text-white"
                            : "border-border bg-background text-foreground"
                        )}
                      >
                        {choice.name}
                        {choice.priceDelta > 0 ? ` (+${formatUsd(choice.priceDelta)})` : ""}
                      </button>
                    );
                  })}
                </div>
              </div>
            ))}

            {customizingFood.addons.length > 0 && (
              <div className="space-y-2">
                <p className="text-xs font-bold uppercase text-muted">{t("foods.addons")}</p>
                <div className="space-y-1.5">
                  {customizingFood.addons.map((addon) => {
                    const checked = draftAddons.includes(addon.id);
                    return (
                      <label
                        key={addon.id}
                        className="flex cursor-pointer items-center justify-between rounded-sm border border-border bg-background px-3 py-2 text-xs font-semibold"
                      >
                        <span className="flex items-center gap-2">
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={(e) =>
                              setDraftAddons((prev) =>
                                e.target.checked
                                  ? [...prev, addon.id]
                                  : prev.filter((id) => id !== addon.id)
                              )
                            }
                            className="h-4 w-4 accent-[var(--primary)]"
                          />
                          {addon.name}
                        </span>
                        <span>+{formatUsd(addon.price)}</span>
                      </label>
                    );
                  })}
                </div>
              </div>
            )}

            <input
              placeholder={t("pos.notesPlaceholder")}
              value={draftNote}
              onChange={(e) => setDraftNote(e.target.value)}
              className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />

            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCustomizingFood(null)}>
                {t("common.cancel")}
              </Button>
              <Button disabled={missingRequiredDraft} onClick={confirmCustomization}>
                {t("pos.addToCart")}
              </Button>
            </div>
          </div>
        )}
      </Modal>

      <QuickOpenShiftModal
        open={shiftModalOpen}
        onClose={() => {
          setShiftModalOpen(false);
          setReopenCheckoutAfterShift(false);
        }}
        onOpened={() => {
          if (reopenCheckoutAfterShift) {
            setReopenCheckoutAfterShift(false);
            setCheckoutOpen(true);
          }
        }}
        registers={registers}
      />

      <QuickCloseShiftModal
        open={closeShiftModalOpen}
        onClose={() => setCloseShiftModalOpen(false)}
        shift={activeShift}
        exchangeRate={khrRate}
      />

      {checkoutOpen && (
        <PosCheckoutModal
          open={checkoutOpen}
          onClose={() => setCheckoutOpen(false)}
          shopName={shop?.name ?? ""}
          totalUsd={estimatedTotal}
          exchangeRate={khrRate}
          paymentMethods={paymentMethods}
          hasActiveShift={Boolean(activeShift)}
          onRequestOpenShift={() => {
            setCheckoutOpen(false);
            setReopenCheckoutAfterShift(true);
            setShiftModalOpen(true);
          }}
          showCompleteNowToggle
          defaultCompleteNow={false}
          allowCodOption={fulfilment === "delivery"}
          loading={createSaleMutation.isPending}
          errorMessage={
            createSaleMutation.isError
              ? createSaleMutation.error instanceof Error
                ? createSaleMutation.error.message
                : t("common.errorTitle")
              : null
          }
          onConfirm={(payload) => createSaleMutation.mutate(payload)}
        />
      )}

      {settlingTabTable?.currentSession && (
        <PosCheckoutModal
          open={Boolean(settlingTabTable)}
          onClose={() => setSettlingTabTable(null)}
          shopName={shop?.name ?? ""}
          totalUsd={Math.max(0, settlingTabTable.currentSession.outstandingBalance)}
          exchangeRate={khrRate}
          paymentMethods={paymentMethods}
          referenceNo={settlingTabTable.currentSession.sessionNumber}
          hasActiveShift={Boolean(activeShift)}
          onRequestOpenShift={() => {
            setSettlingTabTable(null);
            setShiftModalOpen(true);
          }}
          showCompleteNowToggle={false}
          defaultCompleteNow
          loading={settleTabMutation.isPending}
          errorMessage={
            settleTabMutation.isError
              ? settleTabMutation.error instanceof Error
                ? settleTabMutation.error.message
                : t("common.errorTitle")
              : null
          }
          onConfirm={(payload) =>
            settleTabMutation.mutate({ table: settlingTabTable, checkout: payload })
          }
        />
      )}

      {settlingOrder && (
        <PosCheckoutModal
          open={Boolean(settlingOrder)}
          onClose={() => setSettlingOrder(null)}
          shopName={shop?.name ?? ""}
          totalUsd={settlingOrder.summary.total}
          exchangeRate={khrRate}
          paymentMethods={paymentMethods}
          referenceNo={settlingOrder.number}
          hasActiveShift={Boolean(activeShift)}
          onRequestOpenShift={() => {
            setSettlingOrder(null);
            setShiftModalOpen(true);
          }}
          showCompleteNowToggle={settlingOrder.fulfilment === "pickup"}
          defaultCompleteNow={false}
          loading={settleUnpaidMutation.isPending}
          errorMessage={
            settleUnpaidMutation.isError
              ? settleUnpaidMutation.error instanceof Error
                ? settleUnpaidMutation.error.message
                : t("common.errorTitle")
              : null
          }
          onConfirm={(payload) =>
            settleUnpaidMutation.mutate({ order: settlingOrder, checkout: payload })
          }
        />
      )}

      <PosHeldOrdersModal
        open={heldModalOpen}
        onClose={() => setHeldModalOpen(false)}
        heldOrders={heldOrders}
        onResume={handleResumeHeldOrder}
        onDelete={(id) => heldOrdersStore.set((prev) => prev.filter((item) => item.id !== id))}
      />

      <PosOpenTabsModal
        open={openTabsModalOpen}
        onClose={() => setOpenTabsModalOpen(false)}
        tables={allTables}
        shopName={shop?.name ?? ""}
        exchangeRate={khrRate}
        paymentMethods={paymentMethods}
        activeShiftId={activeShift?.id}
        onSelectTableForOrder={(tableId) => {
          setFulfilment("dine_in");
          setSelectedTableId(String(tableId));
          setSubmitGuardError(null);
        }}
        onPrintPreBill={(bill) => setReceiptTarget({ mode: "preliminary", bill })}
        onPrintFinalBill={(bill) => setReceiptTarget({ mode: "final", bill })}
      />

      <PosTablePickerModal
        open={tablePickerOpen}
        onClose={() => setTablePickerOpen(false)}
        floors={allFloors}
        tables={allTables}
        selectedTableId={selectedTableId}
        onSelectTable={(tbl) => {
          setFulfilment("dine_in");
          setSelectedTableId(String(tbl.id));
          setSubmitGuardError(null);
        }}
        onPrintPreBill={(sessionId) => void handlePrintTablePreBill(sessionId)}
        onSettleTable={(tbl) => setSettlingTabTable(tbl)}
      />

      <PosRecentOrdersModal
        open={recentHistoryOpen}
        onClose={() => setRecentHistoryOpen(false)}
        orders={recentPosQuery.data ?? []}
        onSettleOrder={(order) => setSettlingOrder(order)}
        onPrintOrder={(order) => setReceiptTarget({ mode: "order", order })}
      />

      <ConfirmDialog
        open={confirmClearCartOpen}
        onClose={() => setConfirmClearCartOpen(false)}
        onConfirm={() => {
          resetCurrentCart();
          setConfirmClearCartOpen(false);
        }}
        title={t("pos.clearCartTitle")}
        description={t("pos.clearCartDesc")}
        confirmLabel={t("pos.clearCartConfirm")}
        cancelLabel={t("common.cancel")}
      />

      <ThermalReceiptModal
        open={Boolean(receiptTarget)}
        onClose={() => setReceiptTarget(null)}
        order={receiptTarget?.mode === "order" ? receiptTarget.order : undefined}
        bill={
          receiptTarget && receiptTarget.mode !== "order" ? receiptTarget.bill : undefined
        }
        mode={receiptTarget?.mode ?? "order"}
        exchangeRate={khrRate}
      />
    </AdminShell>
  );
}
