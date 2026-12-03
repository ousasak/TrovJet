export type UnitDimension =
  | "WEIGHT"
  | "VOLUME"
  | "COUNT"
  | "LENGTH"
  | "PACKAGING"
  | "OTHER";

export type IngredientStatus = "ACTIVE" | "ARCHIVED";
export type IngredientStockState = "IN_STOCK" | "LOW_STOCK" | "OUT_OF_STOCK";

export type PurchaseOrderStatus =
  | "DRAFT"
  | "SUBMITTED"
  | "APPROVED"
  | "PARTIALLY_RECEIVED"
  | "RECEIVED"
  | "REJECTED"
  | "CANCELLED"
  | "CLOSED";

export type ApprovalStatus = "DRAFT" | "SUBMITTED" | "APPROVED" | "REJECTED";
export type StockCountStatus =
  | "DRAFT"
  | "IN_PROGRESS"
  | "SUBMITTED"
  | "APPROVED"
  | "APPLIED"
  | "REJECTED";

export type StockTransferStatus =
  | "DRAFT"
  | "SUBMITTED"
  | "APPROVED"
  | "DISPATCHED"
  | "RECEIVED"
  | "CANCELLED";

export type WasteCategory =
  | "SPOILAGE"
  | "EXPIRED"
  | "DAMAGED"
  | "OVERPRODUCTION"
  | "PREP_LOSS"
  | "OTHER";

export type ModifierAdjustmentType = "ADD" | "MULTIPLY" | "REPLACE" | "EXCLUDE";

export type MeasurementUnit = {
  id: number;
  restaurantId: number | null;
  code: string;
  name: string;
  nameKm: string | null;
  dimension: UnitDimension;
  symbol: string | null;
  isBase: boolean;
  isSystem: boolean;
  decimalPlaces: number;
  isActive: boolean;
};

export type UnitConversion = {
  id: number;
  restaurantId: number | null;
  fromUnitId: number;
  toUnitId: number;
  fromUnit?: MeasurementUnit | null;
  toUnit?: MeasurementUnit | null;
  factor: number;
  isActive: boolean;
  notes: string | null;
};

export type IngredientConversion = {
  id: number;
  restaurantId: number;
  ingredientId: number;
  fromUnitId: number;
  toUnitId: number;
  fromUnit?: MeasurementUnit | null;
  toUnit?: MeasurementUnit | null;
  factor: number;
  isActive: boolean;
  notes: string | null;
  createdAt?: string | null;
  updatedAt?: string | null;
};

export type IngredientCategory = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  nameKm: string | null;
  description: string | null;
  sortOrder: number;
  isActive: boolean;
  ingredientsCount?: number;
};

export type InventoryLocation = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  nameKm: string | null;
  locationType: string;
  isDefault: boolean;
  isActive: boolean;
};

export type IngredientCostHistory = {
  id: number;
  ingredientId: number;
  sourceType: string;
  sourceId: number | null;
  referenceNumber: string | null;
  previousCost: number | null;
  newCost: number;
  quantityAffected: number | null;
  note: string | null;
  createdByName: string | null;
  effectiveAt: string | null;
};

export type Ingredient = {
  id: number;
  restaurantId: number;
  ingredientCategoryId: number;
  category?: IngredientCategory | null;
  sku: string;
  name: string;
  nameEn: string | null;
  nameKm: string | null;
  imageUrl: string | null;
  description: string | null;
  baseUnitId: number;
  baseUnit?: MeasurementUnit | null;
  purchaseUnitId: number | null;
  purchaseUnit?: MeasurementUnit | null;
  preferredSupplierId: number | null;
  preferredSupplier?: { id: number; code: string; name: string } | null;
  defaultLocationId: number | null;
  defaultLocation?: {
    id: number;
    code: string;
    name: string;
    nameKm?: string | null;
  } | null;
  storageLocation: string | null;
  minimumStock: number;
  reorderLevel: number;
  currentStock: number;
  reservedStock: number;
  availableStock: number;
  stockState: IngredientStockState;
  averageUnitCost: number | null;
  lastPurchaseCost: number | null;
  stockValuationUsd: number;
  trackExpiry: boolean;
  trackBatch: boolean;
  status: IngredientStatus;
  archivedAt: string | null;
  conversions?: IngredientConversion[];
  balances?: Array<{
    id: number;
    locationId: number;
    locationName: string | null;
    onHandQty: number;
    reservedQty: number;
    availableQty: number;
    averageUnitCost: number | null;
  }>;
  batches?: Array<{
    id: number;
    batchNumber: string | null;
    remainingQty: number;
    unitCost: number | null;
    expiryDate: string | null;
    receivedAt: string | null;
    status: string;
  }>;
  supplierLinks?: SupplierIngredientLink[];
  costHistories?: IngredientCostHistory[];
};

export type InventoryTransaction = {
  id: number;
  transactionNumber: string;
  restaurantId: number;
  inventoryLocationId: number;
  locationName: string | null;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  transactionType: string;
  direction: number;
  quantity: number;
  unitId: number;
  unitCode: string | null;
  inputQuantity: number;
  inputUnitCode: string | null;
  conversionFactor: number;
  beforeQty: number;
  afterQty: number;
  unitCost: number | null;
  totalCost: number | null;
  referenceType: string | null;
  referenceId: number | null;
  referenceNumber: string | null;
  batchNumber: string | null;
  expiryDate: string | null;
  notes: string | null;
  createdByName: string | null;
  transactionDate: string | null;
};

export type SupplierIngredientLink = {
  id: number;
  supplierId?: number;
  ingredientId: number;
  ingredientSku?: string | null;
  ingredientName?: string | null;
  baseUnitCode?: string | null;
  purchaseUnitId: number | null;
  purchaseUnitCode: string | null;
  supplierSku: string | null;
  lastUnitPrice: number | null;
  leadTimeDays: number | null;
  isPreferred: boolean;
};

export type Supplier = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  contactPerson: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  taxId: string | null;
  paymentTerms: string | null;
  notes: string | null;
  status: "ACTIVE" | "ARCHIVED";
  archivedAt: string | null;
  purchaseOrdersCount?: number;
  ingredientsCount?: number;
  supplierIngredients?: SupplierIngredientLink[];
  purchaseOrders?: PurchaseOrder[];
  createdAt?: string | null;
};

export type PurchaseOrderItem = {
  id: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  baseUnitCode: string | null;
  purchaseUnitId: number;
  purchaseUnitCode: string | null;
  orderedQty: number;
  receivedQty: number;
  rejectedQty: number;
  remainingQty: number;
  unitCost: number;
  lineTotal: number;
  conversionFactor: number | null;
  notes: string | null;
};

export type GoodsReceiptItem = {
  id: number;
  purchaseOrderItemId: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  purchaseUnitCode: string | null;
  receivedQty: number;
  rejectedQty: number;
  damagedQty: number;
  conversionFactor: number;
  baseReceivedQty: number;
  actualUnitCost: number;
  baseUnitCost: number;
  totalCost: number;
  batchNumber: string | null;
  expiryDate: string | null;
  discrepancyType: string;
  discrepancyNote: string | null;
};

export type GoodsReceipt = {
  id: number;
  receiptNumber: string;
  purchaseOrderId: number;
  poNumber: string | null;
  supplierName: string | null;
  locationName: string | null;
  supplierInvoiceNumber: string | null;
  totalCost: number;
  hasDiscrepancy: boolean;
  discrepancyNotes: string | null;
  notes: string | null;
  receivedByName: string | null;
  receivedAt: string | null;
  items?: GoodsReceiptItem[];
};

export type PurchaseOrder = {
  id: number;
  poNumber: string;
  restaurantId: number;
  supplierId: number;
  supplier?: { id: number; code: string; name: string; phone: string | null } | null;
  inventoryLocationId: number;
  locationName?: string | null;
  status: PurchaseOrderStatus;
  orderDate: string | null;
  expectedDate: string | null;
  subtotal: number;
  discountAmount: number;
  additionalCharges: number;
  totalAmount: number;
  notes: string | null;
  rejectionReason: string | null;
  cancellationReason: string | null;
  itemsCount?: number;
  receiptsCount?: number;
  items?: PurchaseOrderItem[];
  receipts?: GoodsReceipt[];
  createdByName?: string | null;
  approvedByName?: string | null;
  submittedAt?: string | null;
  approvedAt?: string | null;
  rejectedAt?: string | null;
  cancelledAt?: string | null;
  closedAt?: string | null;
  createdAt?: string | null;
};

export type RecipeItem = {
  id: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  ingredientNameKm: string | null;
  baseUnitId: number | null;
  baseUnitCode: string | null;
  averageUnitCost: number | null;
  unitId: number;
  unitCode: string | null;
  quantity: number;
  wastagePercent: number;
  notes: string | null;
};

export type RecipeVersion = {
  id: number;
  version: number;
  servingSize: number;
  yieldQuantity: number;
  totalCostSnapshot: number | null;
  costPerServingSnapshot: number | null;
  changeNote: string | null;
  createdByName: string | null;
  effectiveFrom: string | null;
  itemsSnapshot: unknown[];
};

export type Recipe = {
  id: number;
  restaurantId: number;
  foodId: number;
  foodSlug: string | null;
  foodName: string | null;
  foodCategory: string | null;
  foodSellingPrice: number;
  foodOptionChoiceId: number | null;
  variationName: string | null;
  name: string;
  version: number;
  servingSize: number;
  yieldQuantity: number;
  yieldUnit: string;
  instructions: string | null;
  notes: string | null;
  status: "ACTIVE" | "ARCHIVED";
  cachedTotalCost: number | null;
  cachedUnitCost: number | null;
  costComplete: boolean;
  foodCostPercent: number | null;
  estimatedGrossProfit: number | null;
  costCalculatedAt: string | null;
  items?: RecipeItem[];
  versions?: RecipeVersion[];
  createdAt?: string | null;
  updatedAt?: string | null;
};

export type RecipeCostBreakdown = {
  recipeId: number;
  totalCost: number;
  costPerServing: number;
  yieldQuantity: number;
  costComplete: boolean;
  missingCostIngredients: Array<{ ingredientId: number; sku: string; name: string }>;
  sellingPrice: number;
  foodCostPercent: number | null;
  estimatedGrossProfit: number | null;
  grossMarginPercent: number | null;
  items: Array<{
    id: number;
    ingredientId: number;
    sku: string;
    ingredientName: string;
    ingredientNameKm: string | null;
    unitId: number;
    unitCode: string | null;
    recipeQuantity: number;
    wastagePercent: number;
    grossQuantity: number;
    baseQuantity: number;
    baseUnitCode: string | null;
    averageUnitCost: number | null;
    lineCost: number | null;
    perServingLineCost: number | null;
    costMissing: boolean;
  }>;
};

export type RecipeModifier = {
  id: number;
  foodId: number;
  foodOptionChoiceId: number | null;
  optionChoiceName: string | null;
  foodAddonId: number | null;
  addonName: string | null;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  unitId: number | null;
  unitCode: string | null;
  adjustmentType: ModifierAdjustmentType;
  quantity: number;
  notes: string | null;
};

export type FoodComboItem = {
  id: number;
  comboFoodId: number;
  componentFoodId: number;
  componentFoodName: string | null;
  componentFoodSlug: string | null;
  componentOptionChoiceId: number | null;
  componentOptionChoiceName: string | null;
  quantity: number;
};

export type FoodRecipeSetup = {
  foodId: number;
  foodSlug: string;
  foodName: string;
  isCombo: boolean;
  optionGroups: Array<{
    dbId: number;
    name: string;
    choices: Array<{ dbId: number; name: string; priceDelta: number }>;
  }>;
  addons: Array<{ dbId: number; name: string; price: number }>;
  modifiers: RecipeModifier[];
  comboItems: FoodComboItem[];
};

export type InventoryWaste = {
  id: number;
  wasteNumber: string;
  restaurantId: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  baseUnitCode: string | null;
  unitId: number;
  unitCode: string | null;
  inventoryLocationId: number;
  locationName: string | null;
  wasteCategory: WasteCategory;
  quantity: number;
  baseQuantity: number;
  unitCostSnapshot: number | null;
  totalCost: number;
  reason: string;
  notes: string | null;
  attachmentUrl: string | null;
  batchNumber: string | null;
  status: ApprovalStatus;
  rejectionReason: string | null;
  wasteDate: string | null;
  reportedByName: string | null;
  approvedByName: string | null;
  approvedAt: string | null;
  createdAt: string | null;
};

export type InventoryAdjustment = {
  id: number;
  adjustmentNumber: string;
  restaurantId: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  baseUnitCode: string | null;
  unitId: number;
  unitCode: string | null;
  inventoryLocationId: number;
  locationName: string | null;
  adjustmentType: "IN" | "OUT";
  beforeQty: number;
  adjustedQty: number;
  baseAdjustedQty: number;
  afterQty: number;
  unitCostSnapshot: number | null;
  totalCostImpact: number | null;
  reason: string;
  notes: string | null;
  attachmentUrl: string | null;
  createdByName: string | null;
  createdAt: string | null;
};

export type StockCountItem = {
  id: number;
  ingredientId: number;
  ingredientSku: string | null;
  ingredientName: string | null;
  baseUnitCode: string | null;
  unitCode: string | null;
  systemQty: number;
  countedQty: number | null;
  varianceQty: number;
  unitCostSnapshot: number | null;
  varianceCost: number;
  notes: string | null;
};

export type StockCount = {
  id: number;
  countNumber: string;
  restaurantId: number;
  inventoryLocationId: number;
  locationName: string | null;
  title: string;
  status: StockCountStatus;
  countDate: string | null;
  notes: string | null;
  rejectionReason: string | null;
  totalVarianceCost: number;
  itemsCount?: number;
  items?: StockCountItem[];
  createdByName: string | null;
  approvedByName: string | null;
  appliedByName: string | null;
  appliedAt: string | null;
  createdAt: string | null;
};

export type StockTransferItem = {
  id: number;
  fromIngredientId: number;
  fromIngredientSku: string | null;
  fromIngredientName: string | null;
  toIngredientId: number | null;
  toIngredientName: string | null;
  unitId: number;
  unitCode: string | null;
  requestedQty: number;
  dispatchedQty: number | null;
  receivedQty: number | null;
  unitCostSnapshot: number | null;
  discrepancyNote: string | null;
};

export type StockTransfer = {
  id: number;
  transferNumber: string;
  fromRestaurantId: number;
  fromRestaurantName: string | null;
  toRestaurantId: number;
  toRestaurantName: string | null;
  fromLocationId: number;
  fromLocationName: string | null;
  toLocationId: number;
  toLocationName: string | null;
  status: StockTransferStatus;
  notes: string | null;
  discrepancyNotes: string | null;
  items?: StockTransferItem[];
  createdByName: string | null;
  approvedByName: string | null;
  dispatchedByName: string | null;
  receivedByName: string | null;
  dispatchedAt: string | null;
  receivedAt: string | null;
  createdAt: string | null;
};

export type ExpenseCategory = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  nameKm: string | null;
  description: string | null;
  sortOrder: number;
  isActive: boolean;
  expensesCount?: number;
};

export type Expense = {
  id: number;
  expenseNumber: string;
  restaurantId: number;
  expenseCategoryId: number;
  category?: ExpenseCategory | null;
  description: string;
  amount: number;
  currency: "USD" | "KHR";
  exchangeRateSnapshot: number;
  amountUsd: number;
  expenseDate: string | null;
  paymentMethod: string;
  referenceNumber: string | null;
  attachmentUrl: string | null;
  notes: string | null;
  status: ApprovalStatus;
  rejectionReason: string | null;
  createdByName: string | null;
  approvedByName: string | null;
  approvedAt: string | null;
  createdAt: string | null;
};
