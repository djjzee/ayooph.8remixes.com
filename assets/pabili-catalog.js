(() => {
  'use strict';

  const root = document.getElementById('pabiliCatalogRoot');
  if (!root || !window.AyooWeb) return;

  const web = window.AyooWeb;
  const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[ch]);
  const money = value => '₱' + Number(value || 0).toFixed(2);
  const storeTypes = [
    ['all', 'All stores'], ['food', 'Food'], ['mart', 'Mart'],
    ['pharmacy', 'Pharmacy'], ['other', 'Other']
  ];
  let category = 'all';
  let productCategory = 'all';
  let search = '';
  let selected = new URLSearchParams(location.search).get('branch') || '';
  let busy = false;

  function photo(url, name) {
    const safe = typeof url === 'string' && (
      url.startsWith('/uploads/') ||
      /^https:\/\/(?:cdn\.okya\.co|ucarecdn\.com|www\.jollibee\.com\.ph)\//.test(url)
    );
    return safe
      ? '<img src="' + esc(url) + '" alt="' + esc(name) + '" loading="lazy" referrerpolicy="no-referrer">'
      : '<div class="pc-thumb-placeholder" aria-hidden="true">🛍️</div>';
  }

  function storeCover(store, kind) {
    const url = kind === 'banner' ? store.banner_url : store.poster_url;
    return '<div class="pc-store-' + kind + '">' + (url
      ? photo(url, store.name + ' ' + kind)
      : '<div class="pc-cover-placeholder" aria-hidden="true">' + photo(store.logo_url, store.name) + '</div>') + '</div>';
  }

  function storeIdentity(store) {
    return '<div class="pc-store-identity"><div class="pc-store-logo">' +
      photo(store.logo_url, store.name + ' logo') + '</div><div><h2>' + esc(store.name) +
      '</h2><p>' + esc(store.branch_name) + '</p></div></div>';
  }

  function productCard(product, storeOpen) {
    return '<article class="pc-card pc-product-card" data-pc-product data-pc-product-category="' +
      esc(String(product.category || 'Uncategorized')) + '" data-pc-product-name="' +
      esc(String(product.name || '').toLowerCase()) + '">' +
      photo(product.image_url, product.name) + '<h3>' + esc(product.name) +
      '</h3><span class="pc-product-price">' + money(product.price) +
      ' <small>estimate</small></span><small>' +
      esc(product.price_kind === 'from' ? 'Starting price — confirm options' :
        product.price_kind === 'promotional' ? 'Source promo — confirm current price' :
        product.category || 'Uncategorized') +
      '</small><button type="button" class="pc-add-btn" data-pc-add="' + esc(product.id) +
      '" aria-label="' + esc((product.is_available ? 'Add ' : 'Unavailable: ') +
        product.name + (product.is_available ? ' to Pabili cart' : '')) +
      '" title="' + esc(product.is_available ? 'Add to Pabili cart' : 'Unavailable') +
      '" ' + (!storeOpen || !product.is_available ? 'disabled' : '') + '>+</button></article>';
  }

  function categoryOptions(options, current, attribute) {
    return options.map(([key, label, count]) =>
      '<button type="button" ' + attribute + '="' + esc(key) + '" aria-pressed="' +
      (key === current) + '"><span>' + esc(label) + '</span>' +
      (count === undefined ? '' : '<small>' + Number(count) + '</small>') + '</button>'
    ).join('');
  }

  function cartShell() {
    return '<aside class="pc-cart-sidebar" aria-label="Pabili cart">' +
      '<div class="pc-cart-heading"><div><small>YOUR ORDER</small><h2>Pabili cart</h2></div>' +
      '<span class="pc-cart-count" data-pc-cart-count>0</span></div>' +
      '<div class="pc-cart-items" data-pc-cart-items aria-live="polite"></div>' +
      '<div class="pc-cart-bottom" data-pc-cart-bottom></div></aside>';
  }

  function mobileCartBar() {
    return '<div class="pc-mobile-cart-bar" data-pc-mobile-cart>' +
      '<span data-pc-mobile-cart-total>Cart · 0 items</span>' +
      '<button type="button" data-pc-review>View cart →</button></div>';
  }

  function renderCartSidebar() {
    const list = root.querySelector('[data-pc-cart-items]');
    const bottom = root.querySelector('[data-pc-cart-bottom]');
    if (!list || !bottom) return;

    const items = Array.isArray(web.cart) ? web.cart : [];
    const count = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    const subtotal = items.reduce((sum, item) => sum + Number(item.price || 0) * Number(item.quantity || 0), 0);
    const countEl = root.querySelector('[data-pc-cart-count]');
    if (countEl) countEl.textContent = String(count);
    const mobileTotal = root.querySelector('[data-pc-mobile-cart-total]');
    if (mobileTotal) mobileTotal.textContent = '🛒 ' + count + ' item' + (count === 1 ? '' : 's') + ' · ' + money(subtotal);

    if (!items.length) {
      list.innerHTML = '<div class="pc-cart-empty"><span aria-hidden="true">🛒</span><b>Wala pang laman ang cart</b>' +
        '<p>Pili ng product at pindutin ang + para idagdag dito.</p></div>';
      bottom.innerHTML = '<p class="pc-cart-hint">Estimated prices only. Final delivery and store prices are reviewed before checkout.</p>';
    } else {
      list.innerHTML = items.map(item => {
        const key = esc(String(item.line_key || item.product_id));
        return '<article class="pc-cart-line"><div class="pc-cart-line-photo">' +
          photo(item.image_url, item.name) + '</div><div class="pc-cart-line-detail"><b>' +
          esc(item.name) + '</b>' +
          (item.configuration_summary ? '<small>' + esc(item.configuration_summary) + '</small>' : '') +
          '<small>' + money(item.price) + ' each</small>' +
          '<div class="pc-cart-line-qty"><button type="button" data-pc-minus="' + key +
          '" aria-label="Decrease quantity of ' + esc(item.name) + '">−</button><span>' +
          Number(item.quantity) + '</span><button type="button" data-pc-plus="' + key +
          '" aria-label="Increase quantity of ' + esc(item.name) + '">+</button>' +
          '<button type="button" class="pc-cart-remove" data-pc-remove="' + key +
          '" aria-label="Remove ' + esc(item.name) + '">Remove</button></div></div>' +
          '<strong>' + money(Number(item.price) * Number(item.quantity)) + '</strong></article>';
      }).join('');
      bottom.innerHTML = '<div class="pc-cart-subtotal"><span>Estimated item subtotal</span><b>' +
        money(subtotal) + '</b></div><p class="pc-cart-hint">Excludes delivery fee and possible actual store price adjustments.</p>' +
        '<button type="button" class="pc-review-btn" data-pc-review>Review cart &amp; checkout →</button>';
    }

    list.querySelectorAll('[data-pc-minus]').forEach(btn => btn.onclick = () => web.change(btn.dataset.pcMinus, -1));
    list.querySelectorAll('[data-pc-plus]').forEach(btn => btn.onclick = () => web.change(btn.dataset.pcPlus, 1));
    list.querySelectorAll('[data-pc-remove]').forEach(btn => btn.onclick = () => {
      const key = btn.dataset.pcRemove;
      const item = web.cart.find(row => String(row.line_key || row.product_id) === key);
      if (item) web.change(key, -Number(item.quantity || 0));
    });
    root.querySelectorAll('[data-pc-review]').forEach(btn => btn.onclick = () => web.openCart());
  }

  function applyProductFilters() {
    const field = root.querySelector('[data-pc-search]');
    const query = (field ? field.value : search).trim().toLowerCase();
    const cards = [...root.querySelectorAll('[data-pc-product]')];
    let visible = 0;
    for (const card of cards) {
      const matchesCategory = productCategory === 'all' || card.dataset.pcProductCategory === productCategory;
      const matchesSearch = !query || (card.dataset.pcProductName || '').includes(query);
      card.hidden = !(matchesCategory && matchesSearch);
      if (!card.hidden) visible++;
    }
    const empty = root.querySelector('[data-pc-filter-empty]');
    if (empty) empty.hidden = visible !== 0;
    const title = root.querySelector('[data-pc-products-title]');
    if (title) title.textContent = (productCategory === 'all' ? 'All products' : productCategory) + ' (' + visible + ')';
    root.querySelectorAll('[data-pc-product-category-button]').forEach(btn =>
      btn.setAttribute('aria-pressed', String(btn.dataset.pcProductCategoryButton === productCategory))
    );
  }

  function layout(sidebar, products) {
    return '<div class="pc-shop-layout"><aside class="pc-category-sidebar" aria-label="Categories">' +
      '<h2>Categories</h2><nav class="pc-category-options">' + sidebar + '</nav></aside>' +
      '<section class="pc-products-panel">' + products + '</section>' + cartShell() +
      '</div>' + mobileCartBar();
  }

  function renderBranch(store, all) {
    const branches = all.filter(row => row.brand_slug === store.brand_slug);
    const products = Array.isArray(store.products) ? store.products.filter(product => product.is_available === true) : [];
    const counts = new Map();
    products.forEach(product => {
      const key = String(product.category || 'Uncategorized');
      counts.set(key, (counts.get(key) || 0) + 1);
    });
    if (productCategory !== 'all' && !counts.has(productCategory)) productCategory = 'all';
    const ordered = Array.isArray(store.categories) ? store.categories.map(String).filter(name => counts.has(name)) : [];
    counts.forEach((_count, name) => { if (!ordered.includes(name)) ordered.push(name); });
    const categories = [['all', 'All products', products.length], ...ordered.map(key => [key, key, counts.get(key)])];

    root.insertAdjacentHTML('beforeend',
      '<div class="pc-actions"><button type="button" data-pc-back>← All Pabili stores</button></div>' +
      '<section class="pc-store-header">' + storeCover(store, 'banner') + storeIdentity(store) + '</section>' +
      '<div class="pc-branch-controls"><label>Selected branch<select class="pc-branch-picker" data-pc-branch>' +
      branches.map(branch => '<option value="' + esc(branch.catalog_branch_key) + '" ' +
        (String(branch.id) === String(store.id) ? 'selected' : '') + '>' +
        esc(branch.branch_name + (branch.branch_route_km !== null ? ' · ' + Number(branch.branch_route_km).toFixed(1) + ' km road' : '')) +
        '</option>').join('') + '</select></label><p>' + esc(store.address) + '</p>' +
      (store.branch_error_title ? '<p class="pc-branch-error">' + esc(store.branch_error_title) + '</p>' : '') +
      '<p class="pc-status">' + esc(store.operating_label) + ' · ' + esc(store.branch_message || 'Shopping list available') +
      '</p>' +
      (store.checkout_ready === false && (store.cart_eligible ?? store.is_open)
        ? '<p class="pc-cart-hint">Add available products now. Checkout and payment require final Finance/provider verification.</p>'
        : '') + '</div>' +
      layout(categoryOptions(categories, productCategory, 'data-pc-product-category-button'),
        '<div class="pc-products-head"><h2 data-pc-products-title>All products</h2>' +
        '<input class="pc-search" data-pc-search type="search" value="' + esc(search) +
        '" placeholder="Search this branch items" aria-label="Search branch items"></div>' +
        '<div class="pc-grid pc-product-grid">' + products.map(product => productCard(product, store.cart_eligible ?? store.is_open)).join('') + '</div>' +
        '<p class="pc-empty" data-pc-filter-empty hidden>Walang product na tumutugma sa category o search.</p>' +
        (!products.length ? '<p class="pc-empty">No catalog items have been added for this branch. You can still make a custom shopping list.</p>' : '')
      )
    );

    root.querySelectorAll('[data-pc-product-category-button]').forEach(btn => btn.onclick = () => {
      productCategory = btn.dataset.pcProductCategoryButton;
      applyProductFilters();
    });
    const input = root.querySelector('[data-pc-search]');
    input.addEventListener('input', () => { search = input.value; applyProductFilters(); });
    applyProductFilters();

    root.querySelectorAll('[data-pc-add]').forEach(btn => btn.onclick = async () => {
      const previous = all.find(row => row.brand_slug === store.brand_slug &&
        String(row.id) !== String(store.id) &&
        web.cart.some(item => String(item.store_id) === String(row.id)));
      if (previous && !await web.changeBranch(previous.id, store.id)) return;
      web.add(store.id, btn.dataset.pcAdd);
    });

    root.querySelector('[data-pc-branch]').onchange = async event => {
      const next = all.find(row => row.catalog_branch_key === event.target.value);
      if (!next) return;
      if (await web.changeBranch(store.id, next.id)) {
        selected = event.target.value;
        search = '';
        productCategory = 'all';
        history.replaceState(null, '', '?branch=' + encodeURIComponent(selected));
        render();
      } else event.target.value = selected;
    };
    root.querySelector('[data-pc-back]').onclick = () => {
      selected = '';
      search = '';
      productCategory = 'all';
      history.replaceState(null, '', '/pabili/');
      render();
    };
  }

  function renderStores(data, point) {
    const stores = (data.stores || []).filter(store => category === 'all' || store.type === category);
    const products = point ? stores.flatMap(store => (store.products || []).filter(product => product.is_available === true).map(product =>
      '<article class="pc-card pc-product-card">' + photo(product.image_url, product.name) +
      '<h3>' + esc(product.name) + '</h3><small>' + esc(store.name + ' · ' + store.branch_name) +
      '</small><b>' + money(product.price) + ' estimate</b><button type="button" data-pc-store="' +
      esc(store.catalog_branch_key) + '">View branch items</button></article>'
    )) : [];

    const center = '<h2>Pabili stores</h2><div class="pc-grid pc-store-grid">' + stores.map(store =>
      '<article class="pc-card pc-store-card">' + storeCover(store, 'poster') +
      '<div class="pc-store-body">' + storeIdentity(store) + '<p>' +
      esc(point ? 'Suggested branch: ' + store.branch_name : 'Select a delivery address to resolve the nearest branch') +
      '</p><small>' + esc(store.operating_label) +
      (store.branch_route_km !== null ? ' · ' + Number(store.branch_route_km).toFixed(1) + ' km road' : '') +
      '</small><p>' + esc(store.branch_message) + '</p><button type="button" data-pc-store="' +
      esc(store.catalog_branch_key) + '">View estimated items</button></div></article>'
    ).join('') + '</div>' +
    (stores.length ? '' : '<p class="pc-empty">No active ' + esc(category === 'all' ? 'stores' : category + ' stores') +
      ' were found within ' + Number(data.limits?.delivery_km || 20) + ' km of your address.</p>') +
    (point ? '<h2>Products near your delivery address</h2><div class="pc-grid pc-product-grid">' + products.join('') + '</div>' : '');

    root.insertAdjacentHTML('beforeend', layout(categoryOptions(storeTypes, category, 'data-pc-category'), center));
    root.querySelectorAll('[data-pc-category]').forEach(btn => btn.onclick = () => {
      category = btn.dataset.pcCategory;
      render();
    });
    root.querySelectorAll('[data-pc-store]').forEach(btn => btn.onclick = () => {
      selected = btn.dataset.pcStore;
      search = '';
      productCategory = 'all';
      history.replaceState(null, '', '?branch=' + encodeURIComponent(selected));
      render(true);
    });
  }

  async function render(force = false) {
    if (busy) return;
    busy = true;
    root.setAttribute('aria-busy', 'true');
    try {
      const data = await web.getHomeData(force);
      const all = data.all_stores || [];
      const store = all.find(row => row.catalog_branch_key === selected);
      const point = web.location.lat !== null && web.location.lng !== null;

      root.innerHTML = '<div class="pc-page-heading"><h1>Pabili</h1><p>Food, Mart &amp; Pharmacy</p></div>' +
        '<div class="pc-actions"><a class="pc-link" href="/pabili/?custom=1">Other items / Custom Pabili</a></div>';
      if (data.message) root.insertAdjacentHTML('beforeend', '<p class="pc-empty" role="status">' + esc(data.message) + '</p>');
      if (store) renderBranch(store, all);
      else renderStores(data, point);

      renderCartSidebar();
    } catch (error) {
      root.innerHTML = '<h1>Pabili</h1><p class="pc-empty" role="alert">' + esc(error.message) +
        '</p><p class="pc-empty">Refreshing automatically…</p>';
      window.setTimeout(() => render(true), 5000);
    } finally {
      busy = false;
      root.removeAttribute('aria-busy');
    }
  }

  if (new URLSearchParams(location.search).get('custom') === '1') {
    root.innerHTML = '<h1>Custom Pabili</h1><a href="/pabili/">← Browse Pabili stores</a>';
    web.openCustomPabili();
    return;
  }

  window.addEventListener('ayoo-cart-changed', renderCartSidebar);
  window.addEventListener('ayoo-location-changed', () => {
    selected = '';
    search = '';
    productCategory = 'all';
    render();
  });
  window.addEventListener('ayoo-store-status-updated', () => render());
  setInterval(() => {
    if (!document.hidden && !root.contains(document.activeElement)) render(true);
  }, 60000);
  render(true).then(() => {
    if (new URLSearchParams(location.search).get('cart') === '1') web.openCart();
  });
})();
