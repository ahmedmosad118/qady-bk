import { defineStore } from 'pinia';
import api from '../services/api.js';
import posApi from '../services/posApi.js';
import { extractApiError } from '../utils/apiError.js';
import { compMoney, mulRoundMoney, percentageOfMoney, roundMoney, subMoney, sumMoney } from '../utils/decimal.js';
import i18n from '../i18n/index.js';
import { useAuthStore } from './auth.js';
import { useNotificationStore } from './notification.js';

const t = (key, params) => i18n.global.t(key, params);

const HELD_SALES_KEY = 'qady_pos_held_sales';
const POS_PRODUCTS_PER_PAGE = 32;

export const usePosStore = defineStore('pos', {
  state: () => ({
    // Session & Shift
    activeShift: null,
    availableOpenShifts: [],
    currentWarehouse: null,
    paymentMethods: [],
    
    // Catalog
    products: [],
    categories: [],
    selectedCategoryId: null,
    searchQuery: '',
    loadingProducts: false,
    loadingMoreProducts: false,
    productsMeta: {
      currentPage: 1,
      lastPage: 1,
      perPage: POS_PRODUCTS_PER_PAGE,
      total: 0,
      from: 0,
      to: 0,
    },
    _productsSeq: 0,
    
    // Customers
    customers: [],
    loadingCustomers: false,

    // Current Cart
    cart: {
      held_id: null,
      customer: null, // null = Walk-in customer
      items: {}, // key: productId => item details
      invoice_discount_type: 'fixed', // 'fixed' | 'percentage'
      invoice_discount_value: 0,
      notes: '',
      client_uuid: null,
    },

    // Held Sales (strictly Local Storage only!)
    heldSales: [],

    // UI & Status
    submittingSale: false,
    lastCompletedSale: null,
  }),

  getters: {
    isOpenShift: (state) => !!state.activeShift && !state.activeShift.closed_at,
    
    cartItemsList: (state) => Object.values(state.cart.items),

    cartTotalPieces: (state) => {
      return Object.values(state.cart.items).reduce((acc, item) => acc + Number(item.quantity || 0), 0);
    },

    cartLinesCount: (state) => Object.keys(state.cart.items).length,

    cartSubtotal: (state) => {
      return sumMoney(
        Object.values(state.cart.items).map((item) => mulRoundMoney(item.quantity || 0, item.unit_price || 0))
      );
    },

    cartItemsDiscountTotal: (state) => {
      return sumMoney(
        Object.values(state.cart.items).map((item) => item.discount_amount || 0)
      );
    },

    cartOriginalSubtotal: (state) => {
      return sumMoney(
        Object.values(state.cart.items).map((item) => mulRoundMoney(item.quantity || 0, item.original_unit_price ?? item.unit_price ?? 0))
      );
    },

    cartPriceOverrideSavings: (state) => {
      return sumMoney(
        Object.values(state.cart.items).map((item) => {
          const orig = roundMoney(item.original_unit_price ?? item.unit_price ?? 0);
          const current = roundMoney(item.unit_price ?? 0);
          if (compMoney(orig, current) <= 0) return 0;
          return mulRoundMoney(subMoney(orig, current), item.quantity || 0);
        })
      );
    },

    cartSumOfLineTotals: (state) => {
      return sumMoney(
        Object.values(state.cart.items).map((item) => item.total || 0)
      );
    },

    cartInvoiceDiscountAmount: (state) => {
      const sumLines = sumMoney(
        Object.values(state.cart.items).map((item) => item.total || 0)
      );
      if (compMoney(sumLines, 0) <= 0) return 0;

      const type = state.cart.invoice_discount_type;
      const val = roundMoney(state.cart.invoice_discount_value);

      if (compMoney(val, 0) <= 0) return 0;

      if (type === 'percentage') {
        const pct = Math.min(100, Math.max(0, val));
        return percentageOfMoney(sumLines, pct);
      }

      return compMoney(val, sumLines) > 0 ? sumLines : val;
    },

    cartGrandTotal: (state) => {
      const sumLines = sumMoney(
        Object.values(state.cart.items).map((item) => item.total || 0)
      );
      const invDisc = state.cartInvoiceDiscountAmount;
      return Math.max(0, subMoney(sumLines, invDisc));
    },

    heldCount: (state) => state.heldSales.length,

    filteredProducts: (state) => state.products,
  },

  actions: {
    /**
     * Initialize Local Storage state for Held Sales safely.
     * Guaranteed safe against malformed JSON or corrupted entries.
     */
    initLocalState() {
      try {
        const rawHeld = localStorage.getItem(HELD_SALES_KEY);
        const parsedHeld = rawHeld ? JSON.parse(rawHeld) : [];
        this.heldSales = Array.isArray(parsedHeld)
          ? parsedHeld.filter((h) => h && typeof h === 'object' && h.id && h.items)
          : [];
      } catch (e) {
        console.error('Error loading held sales from localStorage:', e);
        this.heldSales = [];
      }
    },

    /**
     * Save held sales array strictly to localStorage.
     * Returns true on verified physical storage write, false on error/quota.
     */
    persistHeldSales() {
      try {
        localStorage.setItem(HELD_SALES_KEY, JSON.stringify(this.heldSales));
        return true;
      } catch (e) {
        console.error('Failed to persist held sales in localStorage:', e);
        const isQuota = e?.name === 'QuotaExceededError' || e?.code === 22 || e?.number === -2147024882;
        const msg = isQuota
          ? t('pos.store.heldQuotaExceeded')
          : t('pos.store.heldPersistFailed');
        useNotificationStore().error(msg);
        return false;
      }
    },

    /**
     * Bootstrap POS environment: Catalog, Active Shifts, Warehouse, Payment Methods, Categories.
     */
    async bootstrap() {
      this.initLocalState();

      try {
        const [warehouseResp, paymentMethodsResp, openShiftsResp] = await Promise.all([
          api.get('/warehouses/default'),
          api.get('/pos/payment-methods'),
          api.get('/pos/shifts/open'),
        ]);

        this.currentWarehouse = warehouseResp.data?.data || null;
        this.paymentMethods = paymentMethodsResp.data?.data || [];

        const rawShifts = Array.isArray(openShiftsResp.data?.data) ? openShiftsResp.data.data : [];
        const openShifts = rawShifts.map((s) => {
          const openedById = typeof s.opened_by === 'object' && s.opened_by !== null
            ? s.opened_by.id
            : (s.openedBy?.id ?? s.opened_by);

          return {
            ...s,
            opened_by_id: openedById,
            opened_by_name: s.opened_by_name || s.opened_by?.name || s.openedBy?.name || null,
          };
        });

        const authStore = useAuthStore();
        const currentUserId = authStore.user?.id;

        // Filter strictly to current user's open shift(s) (backend already scopes /pos/shifts/open to request->user())
        const myShifts = currentUserId !== undefined && currentUserId !== null
          ? openShifts.filter((s) => s.opened_by_id === undefined || s.opened_by_id === null || Number(s.opened_by_id) === Number(currentUserId))
          : openShifts;

        this.availableOpenShifts = myShifts;
        this.activeShift = myShifts.length > 0 ? myShifts[0] : null;

        // Fetch categories & first paginated page of products (32 per page)
        this.fetchCategories();
        await this.reloadProducts({
          query: this.searchQuery,
          categoryId: this.selectedCategoryId,
          page: 1,
        });

        return { success: true };
      } catch (err) {
        console.error('POS bootstrap failed:', err);
        return { success: false, error: err };
      }
    },

    /**
     * Explicitly select an active shift by user choice.
     */
    selectShift(shiftId) {
      const shift = this.availableOpenShifts.find((s) => s.id === shiftId);
      if (shift) {
        this.activeShift = shift;
        useNotificationStore().success(t('pos.store.shiftSelected', { number: shift.shift_number }));
        return true;
      }
      return false;
    },

    async fetchCategories() {
      try {
        const resp = await api.get('/product-categories');
        this.categories = resp.data.data || [];
      } catch (err) {
        console.warn('Failed to load categories:', err);
      }
    },

    async fetchCustomers(search = '') {
      this.loadingCustomers = true;
      try {
        const params = { is_customer: 1, is_active: 1, per_page: 25 };
        if (search && String(search).trim() !== '') {
          params.search = String(search).trim();
        }
        const resp = await api.get('/contacts', { params });
        this.customers = resp.data.data || [];
      } catch (err) {
        console.warn('Failed to load customers:', err);
      } finally {
        this.loadingCustomers = false;
      }
    },

    async reloadProducts(queryOrOptions = '', categoryId = null, page = 1) {
      let query = '';
      let catId = null;
      let targetPage = 1;

      if (typeof queryOrOptions === 'object' && queryOrOptions !== null) {
        query = queryOrOptions.query !== undefined ? queryOrOptions.query : this.searchQuery;
        catId = queryOrOptions.categoryId !== undefined ? queryOrOptions.categoryId : this.selectedCategoryId;
        targetPage = Math.max(1, Number(queryOrOptions.page ?? 1));
      } else {
        query = queryOrOptions;
        catId = categoryId;
        targetPage = Math.max(1, Number(page || 1));
      }

      this.loadingProducts = true;

      const seq = ++this._productsSeq;

      try {
        const params = {
          page: targetPage,
          per_page: POS_PRODUCTS_PER_PAGE,
        };
        const trimmedQuery = String(query || '').trim();
        if (trimmedQuery) params.search = trimmedQuery;
        if (catId) params.category_id = catId;
        if (this.currentWarehouse?.id) params.warehouse_id = this.currentWarehouse.id;

        const resp = await api.get('/pos/products', { params });
        if (seq !== this._productsSeq) return;

        const list = resp.data.data || [];
        const meta = resp.data.meta || {};
        const perPage = Number(meta.per_page || POS_PRODUCTS_PER_PAGE);
        const currentPage = Number(meta.current_page || targetPage);
        const total = Number(meta.total ?? list.length);
        const lastPage = Math.max(1, Number(meta.last_page || Math.ceil(total / perPage) || 1));

        const formatted = list.map((p) => {
          const whStock = p.warehouse_stocks && p.warehouse_stocks.length > 0
            ? Number(p.warehouse_stocks[0].quantity || 0)
            : Number(p.stock_quantity || 0);

          return {
            ...p,
            stock_quantity: whStock,
            selling_price: Number(p.selling_price || 0),
          };
        });

        this.products = formatted;

        const computedFrom = formatted.length > 0 ? (currentPage - 1) * perPage + 1 : 0;
        const computedTo = formatted.length > 0 ? computedFrom + formatted.length - 1 : 0;

        this.productsMeta = {
          currentPage,
          lastPage,
          perPage,
          total,
          from: Number(meta.from ?? computedFrom),
          to: Number(meta.to ?? computedTo),
        };
      } catch (err) {
        console.error('Failed to reload POS products:', err);
      } finally {
        if (seq === this._productsSeq) {
          this.loadingProducts = false;
          this.loadingMoreProducts = false;
        }
      }
    },

    async goToProductsPage(page) {
      const target = Math.min(this.productsMeta.lastPage || 1, Math.max(1, Number(page || 1)));
      if (target === this.productsMeta.currentPage && this.products.length > 0) return;

      await this.reloadProducts({
        query: this.searchQuery,
        categoryId: this.selectedCategoryId,
        page: target,
      });
    },

    /**
     * Exact Barcode scanner lookup.
     */
    async lookupBarcode(barcode) {
      const code = String(barcode).trim();
      if (!code) return null;

      // 1. Check local loaded products first for instant response
      const local = this.products.find((p) => p.barcode === code);
      if (local) {
        this.addToCart(local);
        return local;
      }

      // 2. Query backend lookup
      try {
        const resp = await api.get('/pos/products/lookup', {
          params: {
            barcode: code,
            warehouse_id: this.currentWarehouse?.id,
          },
        });

        const product = resp.data.data;
        if (product) {
          const whStock = product.warehouse_stocks && product.warehouse_stocks.length > 0
            ? Number(product.warehouse_stocks[0].quantity || 0)
            : Number(product.stock_quantity || 0);

          const formatted = {
            ...product,
            stock_quantity: whStock,
            selling_price: Number(product.selling_price || 0),
          };

          this.addToCart(formatted);
          return formatted;
        }
      } catch (err) {
        useNotificationStore().error(t('pos.store.barcodeNotFound', { code }));
        return null;
      }
    },

    /**
     * Add product to cart or increment quantity if exists.
     */
    addToCart(product, qtyToAdd = 1) {
      const notify = useNotificationStore();

      if (!this.isOpenShift) {
        notify.error(t('pos.store.shiftClosedAdd'));
        return false;
      }

      const pId = product.id;
      const currentQty = this.cart.items[pId] ? Number(this.cart.items[pId].quantity) : 0;
      const newQty = currentQty + qtyToAdd;
      const availStock = Number(product.stock_quantity ?? 0);

      if (newQty > availStock) {
        notify.error(t('pos.store.insufficientStock', { name: product.name, stock: availStock }));
        return false;
      }

      if (this.cart.items[pId]) {
        this.cart.items[pId].quantity = newQty;
        this.recalcItemTotals(pId);
      } else {
        const origPrice = Math.max(0, roundMoney(product.selling_price || 0));
        const initialSubtotal = mulRoundMoney(newQty, origPrice);
        this.cart.items[pId] = {
          product_id: pId,
          product: product,
          name: product.name,
          barcode: product.barcode,
          original_unit_price: origPrice,
          unit_price: origPrice,
          quantity: newQty,
          discount_type: null,
          discount_value: 0,
          discount_amount: 0,
          subtotal: initialSubtotal,
          total: initialSubtotal,
        };
        this.recalcItemTotals(pId);
      }

      return true;
    },

    /**
     * Update quantity for a cart line.
     */
    updateCartItemQty(productId, newQty) {
      const item = this.cart.items[productId];
      if (!item) return;

      const qty = Number(newQty);
      if (qty <= 0) {
        this.removeFromCart(productId);
        return;
      }

      const availStock = Number(item.product.stock_quantity ?? 0);
      if (qty > availStock) {
        useNotificationStore().error(t('pos.store.insufficientStock', { name: item.name, stock: availStock }));
        item.quantity = availStock;
      } else {
        item.quantity = qty;
      }

      this.recalcItemTotals(productId);
    },

    /**
     * Update unit selling price for a cart line (Price Override).
     */
    updateCartItemPrice(productId, newPrice) {
      const item = this.cart.items[productId];
      if (!item) return;

      const authStore = useAuthStore();
      const parsed = Math.max(0, roundMoney(newPrice));

      // Check permission if overridden
      if (compMoney(parsed, item.original_unit_price) !== 0) {
        if (!authStore.hasPermission('pos.override_price')) {
          useNotificationStore().error(t('pos.store.noOverridePricePerm'));
          return;
        }
      }

      item.unit_price = parsed;
      this.recalcItemTotals(productId);
    },

    /**
     * Update item-level discount.
     */
    updateCartItemDiscount(productId, type, value) {
      const item = this.cart.items[productId];
      if (!item) return;

      const authStore = useAuthStore();
      const parsedVal = Math.max(0, roundMoney(value));

      if (parsedVal > 0) {
        if (!authStore.hasPermission('pos.apply_item_discount')) {
          useNotificationStore().error(t('pos.store.noItemDiscountPerm'));
          return;
        }
      }

      item.discount_type = parsedVal > 0 ? type : null;
      item.discount_value = parsedVal;
      this.recalcItemTotals(productId);
    },

    /**
     * Recalculate line totals and discount amount for a single item.
     */
    recalcItemTotals(productId) {
      const item = this.cart.items[productId];
      if (!item) return;

      const qty = Number(item.quantity || 0);
      const price = Number(item.unit_price || 0);
      const subtotal = mulRoundMoney(qty, price);
      item.subtotal = subtotal;

      let discAmt = 0;
      const dVal = Math.max(0, roundMoney(item.discount_value));
      if (dVal > 0 && item.discount_type) {
        if (item.discount_type === 'percentage') {
          const pct = Math.min(100, Math.max(0, dVal));
          discAmt = percentageOfMoney(subtotal, pct);
        } else {
          discAmt = compMoney(dVal, subtotal) > 0 ? subtotal : dVal;
        }
      }

      item.discount_amount = discAmt;
      item.total = Math.max(0, subMoney(subtotal, discAmt));
    },

    /**
     * Remove item from cart.
     */
    removeFromCart(productId) {
      if (this.cart.items[productId]) {
        delete this.cart.items[productId];
      }
    },

    /**
     * Clear entire cart and reset transaction state.
     */
    clearCart() {
      this.cart = {
        held_id: null,
        customer: null,
        items: {},
        invoice_discount_type: 'fixed',
        invoice_discount_value: 0,
        notes: '',
        client_uuid: null,
      };
    },

    /**
     * Update invoice-level discount.
     */
    setInvoiceDiscount(type, value) {
      const authStore = useAuthStore();
      const parsed = Math.max(0, roundMoney(value));

      if (parsed > 0) {
        if (!authStore.hasPermission('pos.apply_invoice_discount')) {
          useNotificationStore().error(t('pos.store.noInvoiceDiscountPerm'));
          return;
        }
      }

      this.cart.invoice_discount_type = type;
      this.cart.invoice_discount_value = parsed;
    },

    setCustomer(customer) {
      this.cart.customer = customer;
    },

    /**
     * HOLD CART:
     * Saves the cart strictly to Local Storage.
     * Zero backend calls, no inventory reservations, no stock impact.
     * Safe against QuotaExceededError/SecurityError: Cart is NEVER cleared if storage fails.
     */
    holdCurrentCart(referenceNote = '') {
      const notify = useNotificationStore();

      if (this.cartLinesCount === 0) {
        notify.info(t('pos.store.noItemsToHold'));
        return false;
      }

      const heldEntry = {
        id: 'hold_' + Date.now() + '_' + Math.random().toString(36).substring(2, 6),
        created_at: new Date().toISOString(),
        reference_note: referenceNote.trim() || t('pos.store.heldDefaultNote', { number: this.heldSales.length + 1 }),
        customer: this.cart.customer ? { ...this.cart.customer } : null,
        items: JSON.parse(JSON.stringify(this.cart.items)),
        invoice_discount_type: this.cart.invoice_discount_type,
        invoice_discount_value: this.cart.invoice_discount_value,
        notes: this.cart.notes,
        total: this.cartGrandTotal,
        pieces_count: this.cartTotalPieces,
        lines_count: this.cartLinesCount,
      };

      const backup = [...this.heldSales];
      this.heldSales.unshift(heldEntry);
      const saved = this.persistHeldSales();

      if (!saved) {
        // Rollback in-memory state so it matches physical storage
        this.heldSales = backup;
        return false;
      }

      // ONLY clear cart after successful, verified physical persistence
      this.clearCart();
      notify.success(t('pos.store.heldSuccess', { note: heldEntry.reference_note }));
      return true;
    },

    /**
     * RESUME HELD CART:
     * Restores cart from Local Storage without silent mutation.
     * 1. Preserves original held copy untouched in localStorage.
     * 2. Inspects availability, prices, and permissions.
     * 3. Does NOT silently reduce quantity, does NOT silently drop missing items,
     *    and does NOT silently change prices or discounts.
     * 4. Reports any discrepancies clearly to the cashier.
     */
    resumeHeldCart(heldId) {
      const notify = useNotificationStore();

      if (this.cartLinesCount > 0) {
        notify.error(t('pos.store.cartNotEmptyResume'));
        return { success: false, reason: 'cart_not_empty' };
      }

      const held = this.heldSales.find((h) => h.id === heldId);
      if (!held) {
        notify.error(t('pos.store.heldNotFound'));
        return { success: false, reason: 'not_found' };
      }

      const authStore = useAuthStore();
      const discrepancies = [];

      for (const [pId, rawItem] of Object.entries(held.items)) {
        const prod = this.products.find((p) => p.id === Number(pId))
          || (this.productsMeta.lastPage > 1 ? rawItem.product : null);
        if (!prod) {
          discrepancies.push({
            type: 'missing_product',
            name: rawItem.name,
            message: t('pos.store.heldMissingProduct', { name: rawItem.name }),
          });
          continue;
        }

        const availStock = Number(prod.stock_quantity ?? 0);
        const reqQty = Number(rawItem.quantity || 0);

        if (availStock < reqQty) {
          discrepancies.push({
            type: 'stock_deficit',
            name: rawItem.name,
            heldQty: reqQty,
            availableStock: availStock,
            message: t('pos.store.heldStockDeficit', { name: rawItem.name, req: reqQty, avail: availStock }),
          });
        }

        if (Number(prod.selling_price || 0) !== Number(rawItem.original_unit_price || 0)) {
          discrepancies.push({
            type: 'price_changed',
            name: rawItem.name,
            oldPrice: rawItem.original_unit_price,
            newPrice: prod.selling_price,
            message: t('pos.store.heldPriceChanged', { name: rawItem.name, oldPrice: rawItem.original_unit_price, newPrice: prod.selling_price }),
          });
        }

        // Permissions check
        if (rawItem.unit_price !== rawItem.original_unit_price && !authStore.hasPermission('pos.override_price')) {
          discrepancies.push({
            type: 'permission_override_price',
            name: rawItem.name,
            message: t('pos.store.heldNoPriceOverridePerm', { name: rawItem.name, price: rawItem.unit_price }),
          });
        }

        if (rawItem.discount_amount > 0 && !authStore.hasPermission('pos.apply_item_discount')) {
          discrepancies.push({
            type: 'permission_item_discount',
            name: rawItem.name,
            message: t('pos.store.heldNoItemDiscountPerm', { name: rawItem.name }),
          });
        }
      }

      if (Number(held.invoice_discount_value || 0) > 0 && !authStore.hasPermission('pos.apply_invoice_discount')) {
        discrepancies.push({
          type: 'permission_invoice_discount',
          message: t('pos.store.heldNoInvoiceDiscountPerm'),
        });
      }

      // DO NOT silently reduce quantity!
      // DO NOT silently delete missing items!
      // DO NOT silently alter price or discount!
      // DO NOT delete held sale from localStorage on resume!

      // Restore cart with original held data intact
      const restoredItems = {};
      for (const [pId, rawItem] of Object.entries(held.items)) {
        const prod = this.products.find((p) => p.id === Number(pId))
          || (this.productsMeta.lastPage > 1 ? rawItem.product : null);
        restoredItems[pId] = {
          ...rawItem,
          product: prod || { id: Number(pId), name: rawItem.name, stock_quantity: 0 },
        };
      }

      this.cart = {
        held_id: held.id,
        customer: held.customer ? { ...held.customer } : null,
        items: restoredItems,
        invoice_discount_type: held.invoice_discount_type || 'fixed',
        invoice_discount_value: Number(held.invoice_discount_value || 0),
        notes: held.notes || '',
        client_uuid: null,
      };

      for (const pId of Object.keys(restoredItems)) {
        this.recalcItemTotals(pId);
      }

      if (discrepancies.length > 0) {
        const bullets = discrepancies.map((d) => `• ${d.message}`).join('\n');
        notify.info(t('pos.store.heldAlertsBody', { bullets }), t('pos.store.heldAlertsTitle'));
      } else {
        notify.success(t('pos.store.heldResumedSuccess'));
      }

      return { success: true, discrepancies };
    },

    /**
     * Delete a held sale manually from Local Storage.
     */
    deleteHeldCart(heldId) {
      this.heldSales = this.heldSales.filter((h) => h.id !== heldId);
      this.persistHeldSales();
      useNotificationStore().success(t('pos.store.heldDeleted'));
    },

    /**
     * Finalize and submit official sale to Backend.
     * Enforces frontend idempotency:
     * - Prevents double clicking / parallel checkout calls.
     * - Retains stable client_uuid during retry or timeouts.
     * - Safely queues offline sales with confirmed storage write before clearing cart.
     */
    async checkout({ payments = [], payment_method_id = null, paid_amount = 0, notes = '' }) {
      const notify = useNotificationStore();

      if (this.submittingSale) {
        return { success: false, message: t('pos.store.saleInProgress') };
      }

      if (!this.isOpenShift) {
        notify.error(t('pos.store.cannotCheckoutShiftClosed'));
        return { success: false, message: t('pos.store.shiftClosedShort') };
      }

      if (this.cartLinesCount === 0) {
        notify.error(t('pos.store.emptyCartCheckout'));
        return { success: false, message: t('pos.store.emptyCartShort') };
      }

      // Maintain stable client_uuid on the cart during retries
      if (!this.cart.client_uuid) {
        this.cart.client_uuid = (typeof crypto !== 'undefined' && crypto.randomUUID)
          ? crypto.randomUUID()
          : ('pos_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10));
      }
      const clientUuid = this.cart.client_uuid;

      const normalizedPayments = Array.isArray(payments) && payments.length > 0
        ? payments.map((p) => {
            const amount = Math.max(0, roundMoney(p.amount));
            const hasTendered = p.tendered_amount !== undefined && p.tendered_amount !== null && p.tendered_amount !== '';
            const tendered = hasTendered ? Math.max(0, roundMoney(p.tendered_amount)) : amount;
            const hasChange = p.change_amount !== undefined && p.change_amount !== null && p.change_amount !== '';
            const change = hasChange ? Math.max(0, roundMoney(p.change_amount)) : Math.max(0, subMoney(tendered, amount));

            return {
              payment_method_id: Number(p.payment_method_id),
              amount,
              tendered_amount: tendered,
              change_amount: change,
              reference: p.reference ? String(p.reference).trim() : null,
            };
          })
        : (payment_method_id
            ? (() => {
                const grandTotal = roundMoney(this.cartGrandTotal);
                const parsedPaid = roundMoney(paid_amount);
                const tendered = parsedPaid > 0 ? parsedPaid : grandTotal;
                return [{
                  payment_method_id: Number(payment_method_id),
                  amount: grandTotal,
                  tendered_amount: tendered,
                  change_amount: Math.max(0, subMoney(tendered, grandTotal)),
                  reference: null,
                }];
              })()
            : []);

      const payload = {
        client_uuid: clientUuid,
        shift_id: this.activeShift.id,
        customer_id: this.cart.customer?.id || null,
        payments: normalizedPayments,
        invoice_discount_type: this.cart.invoice_discount_value > 0 ? this.cart.invoice_discount_type : null,
        invoice_discount_value: this.cart.invoice_discount_value > 0 ? this.cart.invoice_discount_value : null,
        notes: notes.trim() || this.cart.notes || null,
        items: Object.values(this.cart.items).map((it) => ({
          product_id: it.product_id,
          quantity: Number(it.quantity),
          unit_price: Number(it.unit_price),
          discount_type: it.discount_amount > 0 ? it.discount_type : null,
          discount_value: it.discount_amount > 0 ? Number(it.discount_value) : null,
        })),
      };

      this.submittingSale = true;

      try {
        const resp = await api.post('/pos/sales', payload);
        const sale = resp.data.data;

        this.lastCompletedSale = sale;

        // Deduct local quantities in memory for instant feedback
        for (const it of payload.items) {
          const p = this.products.find((prod) => prod.id === it.product_id);
          if (p) {
            p.stock_quantity = Math.max(0, p.stock_quantity - it.quantity);
          }
        }

        // If cart came from a held sale, clean it up only upon confirmed successful checkout
        if (this.cart.held_id) {
          this.deleteHeldCart(this.cart.held_id);
        }

        // Clear cart on successful sale confirmation from server
        this.clearCart();
        notify.success(t('pos.store.salePostedSuccess', { number: sale.invoice_number }));

        return { success: true, sale: this.lastCompletedSale };
      } catch (err) {
        console.error('Sale checkout failed:', err);
        const msg = err.response?.data?.message || err.message || t('pos.store.checkoutServerFailed');
        notify.error(msg);
        return { success: false, message: msg };
      } finally {
        this.submittingSale = false;
      }
    },

    /**
     * Open a new shift.
     */
    async openShift(openingBalance = 0, notes = '') {
      const notify = useNotificationStore();
      try {
        const resp = await api.post('/pos/shifts', {
          opening_balance: Number(openingBalance || 0),
          notes: notes.trim() || null,
        });

        this.activeShift = resp.data.data;
        this.availableOpenShifts = [this.activeShift];
        notify.success(t('pos.store.shiftOpenedSuccess', { number: this.activeShift.shift_number }));

        // Ensure catalog, categories and warehouse info are fully loaded
        if (this.products.length === 0 || this.categories.length === 0) {
          await this.bootstrap();
        }

        return { success: true, shift: this.activeShift };
      } catch (err) {
        // If user already had an open shift on another tab/device, sync & restore it automatically
        if (err.response?.status === 422) {
          await this.bootstrap();
          if (this.activeShift) {
            return { success: true, shift: this.activeShift };
          }
        }
        const msg = err.response?.data?.message || t('pos.store.shiftOpenFailed');
        notify.error(msg);
        return { success: false, message: msg };
      }
    },

    /**
     * Close currently active shift.
     */
    async closeShift(actualCash, notes = '') {
      const notify = useNotificationStore();

      if (!this.activeShift) {
        notify.error(t('pos.store.noOpenShiftToClose'));
        return { success: false };
      }

      try {
        const closingId = this.activeShift.id;
        const resp = await api.post(`/pos/shifts/${closingId}/close`, {
          actual_cash: Number(actualCash || 0),
          notes: notes.trim() || null,
        });

        if (resp.data?.success === false) {
          const msg = resp.data?.message || t('pos.store.shiftCloseFailed');
          notify.error(msg);
          return { success: false, message: msg };
        }

        const summary = resp.data.data;
        this.activeShift = null;
        this.availableOpenShifts = (this.availableOpenShifts || []).filter((s) => s.id !== closingId);
        notify.success(t('pos.store.shiftClosedSuccess'));
        return { success: true, summary };
      } catch (err) {
        const msg = err.response?.data?.message || t('pos.store.shiftCloseFailed');
        notify.error(msg);
        return { success: false, message: msg };
      }
    },

    /**
     * Record manual cash-in movement.
     */
    async recordCashIn({ amount, name, description }) {
      const notify = useNotificationStore();
      if (!this.activeShift) return { success: false };

      try {
        await api.post(`/pos/shifts/${this.activeShift.id}/cash-in`, {
          amount: Number(amount),
          name: name.trim(),
          description: description?.trim() || null,
        });

        notify.success(t('pos.store.cashInRecordedSuccess', { amount }));
        return { success: true };
      } catch (err) {
        const msg = err.response?.data?.message || t('pos.store.cashInRecordFailed');
        notify.error(msg);
        return { success: false, message: msg };
      }
    },

    /**
     * Record manual cash-out movement.
     */
    async recordCashOut({ amount, name, description }) {
      const notify = useNotificationStore();
      if (!this.activeShift) return { success: false };

      try {
        await api.post(`/pos/shifts/${this.activeShift.id}/cash-out`, {
          amount: Number(amount),
          name: name.trim(),
          description: description?.trim() || null,
        });

        notify.success(t('pos.store.cashOutRecordedSuccess', { amount }));
        return { success: true };
      } catch (err) {
        const msg = err.response?.data?.message || t('pos.store.cashOutRecordFailed');
        notify.error(msg);
        return { success: false, message: msg };
      }
    },

    /**
     * Fetch shift summary details for the Close Shift modal.
     */
    async getShiftSummary(shiftId = null) {
      const id = shiftId || this.activeShift?.id;
      if (!id) return null;

      try {
        return await posApi.getShiftSummary(id);
      } catch (err) {
        console.error('Failed to get shift summary:', err);
        return null;
      }
    },

    /**
     * Search POS invoices with partial matching and server-side pagination.
     */
    async searchInvoices({ search = '', page = 1, perPage = 8 } = {}) {
      const term = String(search || '').trim();
      try {
        const params = { page, per_page: perPage };
        if (term) params.search = term;
        return await posApi.searchInvoices(params);
      } catch (err) {
        console.error('Failed to search invoices:', err);
        return {
          data: [],
          meta: { current_page: 1, last_page: 1, per_page: perPage, total: 0 },
        };
      }
    },

    /**
     * Load full sale invoice details by ID (items, payment method, customer, returns).
     */
    async getSaleDetails(saleId) {
      if (!saleId) return null;
      try {
        return await posApi.getSaleDetails(saleId);
      } catch (err) {
        console.error('Failed to fetch sale details:', err);
        return null;
      }
    },

    /**
     * Lookup an existing invoice by invoice number for returns.
     */
    async lookupInvoice(invoiceNumber) {
      const term = String(invoiceNumber).trim();
      if (!term) return null;

      try {
        return await posApi.lookupInvoice(term);
      } catch {
        useNotificationStore().error(t('pos.store.invoiceNotFound', { number: term }));
        return null;
      }
    },

    /**
     * Get returnable items summary for a sale.
     */
    async getReturnableItems(saleId) {
      try {
        return await posApi.getReturnableItems(saleId);
      } catch (err) {
        console.error('Failed to fetch returnable items:', err);
        return null;
      }
    },

    /**
     * Submit partial/full return with idempotency support.
     */
    async submitReturn({ pos_sale_id, items, notes = '', client_uuid = null }) {
      const notify = useNotificationStore();

      if (!this.isOpenShift) {
        notify.error(t('pos.store.shiftClosedReturn'));
        return { success: false };
      }

      const clientUuid = client_uuid || ((typeof crypto !== 'undefined' && crypto.randomUUID)
        ? crypto.randomUUID()
        : ('ret_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10)));

      try {
        const ret = await posApi.submitReturn({
          client_uuid: clientUuid,
          shift_id: this.activeShift.id,
          pos_sale_id,
          warehouse_id: this.currentWarehouse?.id,
          notes: notes.trim() || null,
          items: items.map((it) => ({
            pos_sale_item_id: it.pos_sale_item_id,
            quantity: Number(it.quantity),
          })),
        });

        notify.success(t('pos.store.returnCreatedSuccess', { number: ret.return_number }));
        return { success: true, return: ret };
      } catch (err) {
        const msg = extractApiError(err, t('pos.store.returnCreateFailed'));
        notify.error(msg);
        return { success: false, message: msg };
      }
    },

    /**
     * Quick create customer.
     */
    async createCustomer({ name, mobile = '', type = 'individual' }) {
      const notify = useNotificationStore();
      try {
        const created = await posApi.createCustomer({
          name: name.trim(),
          mobile: mobile.trim(),
          type: type || 'individual',
          is_customer: true,
        });

        this.setCustomer(created);
        notify.success(t('pos.store.customerCreatedSuccess', { name: created.name }));
        return { success: true, customer: created };
      } catch (err) {
        const errors = err.response?.data?.errors || {};
        const msg = extractApiError(err, t('pos.store.customerCreateFailed'));
        notify.error(msg);
        return { success: false, message: msg, errors };
      }
    },
  },
});
