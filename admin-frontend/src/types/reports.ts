import type { OrderStatus } from "./orders";
import type { AdminShop } from "./settings";

export type RevenueSeriesPoint = {
  date: string;
  revenue: number;
  bookedRevenue?: number;
  collectedRevenue?: number;
  orders: number;
};

export type TopSellingProduct = {
  foodId: string;
  name: string;
  emoji: string | null;
  imageUrl?: string | null;
  quantitySold: number;
  revenue: number;
};

export type AdminOverview = {
  shop: AdminShop | null;
  restaurants: {
    total: number;
    approved: number;
    pending: number;
    rejected: number;
    suspended: number;
  };
  foods: {
    total: number;
    available: number;
    popular: number;
  };
  orders: {
    total: number;
    pending: number;
    active: number;
    delivered: number;
    cancelled: number;
    refunded?: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
  };
  today: {
    date?: string;
    orders: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
    onlineOrders: number;
    posOrders: number;
  };
  ordersByStatus: Record<OrderStatus, number>;
  ordersByChannel: {
    storefront: number;
    pos: number;
  };
  revenueSeries: RevenueSeriesPoint[];
  topFoods: TopSellingProduct[];
  categories: number;
  coupons: number;
  users: number;
  customers: number;
};

export type PeriodSummaryMetrics = {
  totalOrders: number;
  pendingOrders: number;
  activeOrders: number;
  deliveredOrders: number;
  cancelledOrders: number;
  refundedOrders: number;
  grossSales: number;
  discounts: number;
  deliveryFees: number;
  serviceFees: number;
  bookedRevenue: number;
  collectedRevenue: number;
  outstandingBalance: number;
  refundedAmount: number;
};

export type SalesReport = {
  timezone?: string;
  range: {
    from: string;
    to: string;
  };
  summary: {
    totalOrders: number;
    deliveredOrders: number;
    cancelledOrders: number;
    refundedOrders?: number;
    grossSales: number;
    discounts: number;
    deliveryFees: number;
    serviceFees: number;
    netRevenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
    averageOrderValue: number;
  };
  periods?: {
    today: PeriodSummaryMetrics;
    week: PeriodSummaryMetrics;
    month: PeriodSummaryMetrics;
  };
  byChannel: {
    storefront: { orders: number; revenue: number; bookedRevenue?: number; collectedRevenue?: number; outstandingBalance?: number };
    pos: { orders: number; revenue: number; bookedRevenue?: number; collectedRevenue?: number; outstandingBalance?: number };
  };
  byPaymentMethod: Array<{
    method: string;
    orders: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
  }>;
  dailySeries: RevenueSeriesPoint[];
  topProducts: TopSellingProduct[];
  paymentsLedger?: {
    settledTransactionsCount: number;
    settledTotalUsd: number;
    pendingTransactionsCount: number;
    pendingTotalUsd: number;
    confirmedRefundsUsd: number;
    byCashier: Array<{
      cashierUserId: number | null;
      cashierName: string;
      transactions: number;
      collectedUsd: number;
      refundedUsd: number;
    }>;
  };
};

export type InventoryDashboardData = {
  timezone: string;
  range: { from: string; to: string };
  cards: {
    totalIngredients: number;
    totalStockItems: number;
    lowStockIngredients: number;
    outOfStockIngredients: number;
    inventoryValuationUsd: number;
    pendingPurchaseOrders: number;
    pendingGoodsReceipts: number;
    totalWasteCostUsd: number;
    actualIngredientCogsUsd: number;
    estimatedRecipeCostUsd: number;
    foodCostPercent: number;
  };
  charts: {
    trends: Array<{
      date: string;
      purchasedCostUsd: number;
      consumedCogsUsd: number;
      wasteCostUsd: number;
    }>;
    topConsumedIngredients: Array<{
      ingredientId: number;
      sku: string;
      name: string;
      unitCode: string | null;
      consumedQty: number;
      totalCostUsd: number;
    }>;
    topExpensiveIngredients: Array<{
      ingredientId: number;
      sku: string;
      name: string;
      stockValuationUsd: number;
      consumedCostUsd: number;
      averageUnitCost: number | null;
    }>;
    menuGrossProfitComparison: Array<MenuProfitabilityRow>;
    branchComparison: Array<{
      restaurantId: number;
      slug: string;
      name: string;
      inventoryValuationUsd: number;
      lowStockCount: number;
      actualCogsUsd: number;
    }>;
  };
  alerts: {
    lowStock: Array<{
      ingredientId: number;
      sku: string;
      name: string;
      nameKm: string | null;
      availableStock: number;
      minimumStock: number;
      reorderLevel: number;
      unitCode: string | null;
    }>;
    outOfStock: Array<{
      ingredientId: number;
      sku: string;
      name: string;
      nameKm: string | null;
      availableStock: number;
      unitCode: string | null;
    }>;
    expiringBatches: Array<{
      batchId: number;
      ingredientId: number;
      sku: string;
      ingredientName: string;
      batchNumber: string | null;
      remainingQty: number;
      unitCode: string | null;
      expiryDate: string | null;
      daysLeft: number;
    }>;
    costIncreases: Array<{
      ingredientId: number;
      sku: string;
      name: string;
      previousCost: number | null;
      newCost: number;
      percentChange: number;
      referenceNumber: string | null;
      effectiveAt: string | null;
    }>;
    notifications: Array<{
      id: number;
      type: string;
      title: string;
      message: string;
      payload: unknown;
      createdAt: string | null;
    }>;
  };
};

export type MenuProfitabilityRow = {
  foodId: number;
  foodSlug: string;
  name: string;
  category: string | null;
  variationName: string | null;
  available: boolean;
  hasRecipe: boolean;
  recipeId: number | null;
  sellingPrice: number;
  netSalesPrice: number;
  recipeCost: number | null;
  costPerServing: number | null;
  costComplete: boolean;
  missingCostIngredients: Array<{ ingredientId: number; sku: string; name: string }>;
  foodCostPercent: number | null;
  estimatedGrossProfit: number | null;
  grossMarginPercent: number | null;
  costChangeUsd: number | null;
  lastCostUpdate: string | null;
  qtySold: number;
  periodNetSales: number;
  periodActualCogs: number;
};

export type MenuProfitabilityReport = {
  timezone: string;
  range: { from: string; to: string };
  taxBasis: string;
  items: MenuProfitabilityRow[];
  highlights: {
    highestIngredientCost: MenuProfitabilityRow[];
    lowestFoodCostPercent: MenuProfitabilityRow[];
    highestGrossProfit: MenuProfitabilityRow[];
    lowMarginProducts: MenuProfitabilityRow[];
    costIncreasedProducts: MenuProfitabilityRow[];
    missingRecipes: Array<{
      foodId: number;
      foodSlug: string;
      name: string;
      category: string | null;
      sellingPrice: number;
    }>;
  };
};

export type ProfitReport = {
  timezone: string;
  range: { from: string; to: string };
  restaurant: { id: number; slug: string; name: string };
  summary: {
    grossSales: number;
    discounts: number;
    refunds: number;
    netSales: number;
    deliveryAndServiceFees: number;
    collectedRevenue: number;
    actualIngredientCogs: number;
    theoreticalRecipeCogs: number;
    cogsVariance: number;
    foodCostPercent: number;
    grossProfit: number;
    grossMarginPercent: number;
    approvedWasteCost: number;
    operatingExpenses: number;
    operatingProfit: number;
    operatingMarginPercent: number;
  };
  expensesByCategory: Array<{
    categoryId: number;
    code: string | null;
    name: string;
    nameKm: string | null;
    count: number;
    amountUsd: number;
  }>;
  calculationScope: {
    taxBasis: string;
    cogsBasis: string;
    operatingProfitBasis: string;
    dataQuality: {
      totalOrderItemsEvaluated: number;
      itemsWithoutRecipe: number;
      itemsWithIncompleteIngredientCost: number;
      approvedWasteCostTrackedSeparately: number;
    };
  };
};

export type BusinessAnalyticsOverview = {
  timezone: string;
  preset: string;
  range: { from: string; to: string };
  previousRange: { from: string; to: string };
  restaurantCount: number;
  kpis: {
    ordersCount: number;
    cancelledOrdersCount: number;
    refundedOrdersCount: number;
    uniqueCustomersCount: number;
    grossSales: number;
    discounts: number;
    refunds: number;
    netSales: number;
    averageOrderValue: number;
    deliveryAndServiceFees: number;
    collectedRevenue: number;
    actualIngredientCogs: number;
    theoreticalRecipeCogs: number;
    foodCostPercent: number;
    grossProfit: number;
    grossMarginPercent: number;
    approvedWasteCost: number;
    operatingExpenses: number;
    operatingProfit: number;
    operatingMarginPercent: number;
    deliveriesTotal: number;
    deliveriesCompleted: number;
    deliveryCompletionRatePercent: number;
    loyaltyPointsEarned: number;
    loyaltyPointsRedeemed: number;
    promotionDiscountUsd: number;
    netSalesGrowthPercent: number;
    ordersGrowthPercent: number;
    grossProfitGrowthPercent: number;
    operatingProfitGrowthPercent: number;
  };
  dailyTrend: Array<{
    date: string;
    ordersCount: number;
    grossSales: number;
    discounts: number;
    refunds: number;
    netSales: number;
    collectedRevenue: number;
  }>;
  channelBreakdown: Array<{
    channel: string;
    ordersCount: number;
    netSales: number;
    collectedRevenue: number;
  }>;
  fulfilmentBreakdown: Array<{
    fulfilment: string;
    ordersCount: number;
    netSales: number;
  }>;
  paymentBreakdown: Array<{
    method: string;
    ordersCount: number;
    netSales: number;
  }>;
};
