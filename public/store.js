'use strict';

const API = '/api';

const app = {
  user: null,
  products: [],
  categories: [],
  cart: [],
  orders: []
};

const $ = (id) => document.getElementById(id);

function escapeHTML(value) {
  return String(value ?? '').replace(/[&<>"']/g, c => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  })[c]);
}

function showMessage(message, error = false) {
  const box = $('message');
  if (!box) return;

  box.textContent = message;
  box.className = error ? 'message error' : 'message success';
  box.hidden = false;
}

function hideMessage() {
  const box = $('message');
  if (box) box.hidden = true;
}

async function request(path, method = 'GET', data = null) {
  const options = {
    method,
    credentials: 'same-origin',
    headers: {}
  };

  if (data !== null) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(data);
  }

  const response = await fetch(API + path, options);

  let body = {};
  try {
    body = await response.json();
  } catch {
    throw new Error('Invalid server response.');
  }

  if (!response.ok) {
    throw new Error(body.error || `Request failed (${response.status})`);
  }

  return body;
}

function showView(name) {
  document.querySelectorAll('.page').forEach(page => {
    page.hidden = page.id !== `page-${name}`;
  });

  document.querySelectorAll('[data-view]').forEach(link => {
    link.classList.toggle('active', link.dataset.view === name);
  });

  hideMessage();

  if (name === 'cart') loadCart();
  if (name === 'orders') loadOrders();
  if (name === 'admin') loadAdmin();
}

function navigate(name) {
  showView(name);
  location.hash = name;
}

function updateNavigation() {
  const nav = $('nav');
  if (!nav) return;

  let links = `
    <button data-view="home" onclick="navigate('home')">Products</button>
  `;

  if (app.user) {
    links += `
      <button data-view="cart" onclick="navigate('cart')">My Cart</button>
      <button data-view="orders" onclick="navigate('orders')">My Orders</button>
      <span class="welcome">Hello, ${escapeHTML(app.user.username)}</span>
      <button onclick="logout()">Logout</button>
    `;

    if (Number(app.user.is_admin) === 1) {
      links += `
        <button data-view="admin" onclick="navigate('admin')">Admin</button>
      `;
    }
  } else {
    links += `
      <button data-view="login" onclick="navigate('login')">Login</button>
      <button data-view="register" onclick="navigate('register')">Register</button>
    `;
  }

  nav.innerHTML = links;
}

async function loadUser() {
  try {
    const result = await request('/auth/me');
    app.user = result.data || result;
  } catch {
    app.user = null;
  }

  updateNavigation();
}

async function loadProducts() {
  try {
    const result = await request('/catalog/products');
    app.products = result.data || [];

    const list = $('product-list');
    if (!list) return;

    if (app.products.length === 0) {
      list.innerHTML = '<p>No products available.</p>';
      return;
    }

    list.innerHTML = app.products.map(product => `
      <article class="product-card">
        <h3>${escapeHTML(product.name)}</h3>
        <p>Price: $${Number(product.price).toFixed(2)}</p>
        <p>Available: ${Number(product.stock)}</p>
        <button onclick="addToCart(${Number(product.id)})">
          Add to Cart
        </button>
      </article>
    `).join('');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function addToCart(productId) {
  if (!app.user) {
    showMessage('Please login before adding products to your cart.', true);
    navigate('login');
    return;
  }

  try {
    await request('/cart', 'POST', {
      product_id: productId,
      qty: 1
    });

    showMessage('Product added to cart.');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function login(event) {
  event.preventDefault();

  try {
    const result = await request('/auth/login', 'POST', {
      username: $('login-username').value,
      password: $('login-password').value
    });

    app.user = result.data || result;
    updateNavigation();
    showMessage('Login successful.');
    navigate('home');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function register(event) {
  event.preventDefault();

  const password = $('register-password').value;
  const confirm = $('register-confirm').value;

  if (password !== confirm) {
    showMessage('Passwords do not match.', true);
    return;
  }

  try {
    await request('/auth/register', 'POST', {
      username: $('register-username').value,
      password
    });

    showMessage('Account created. You can now login.');
    navigate('login');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function logout() {
  try {
    await request('/auth/logout', 'POST');
    app.user = null;
    app.cart = [];
    updateNavigation();
    navigate('home');
    showMessage('You have logged out.');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function loadCart() {
  if (!app.user) {
    showMessage('Please login to view your cart.', true);
    return;
  }

  try {
    const result = await request('/cart');
    app.cart = result.data || [];

    const rows = $('cart-items');
    if (!rows) return;

    if (app.cart.length === 0) {
      rows.innerHTML = '<tr><td colspan="5">Your cart is empty.</td></tr>';
    } else {
      rows.innerHTML = app.cart.map(item => {
        const product = app.products.find(
          p => Number(p.id) === Number(item.product_id)
        );

        return `
          <tr>
            <td>${escapeHTML(product?.name || `Product #${item.product_id}`)}</td>
            <td>$${Number(item.unit_price).toFixed(2)}</td>
            <td>
              <input type="number" min="1"
                id="qty-${Number(item.id)}"
                value="${Number(item.qty)}">
            </td>
            <td>$${Number(item.subtotal).toFixed(2)}</td>
            <td>
              <button onclick="updateCart(${Number(item.id)})">Update</button>
              <button onclick="removeCart(${Number(item.id)})">Remove</button>
            </td>
          </tr>
        `;
      }).join('');
    }

    $('cart-total').textContent = Number(result.total || 0).toFixed(2);
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function updateCart(id) {
  const qty = Number($(`qty-${id}`).value);

  if (!Number.isInteger(qty) || qty < 1) {
    showMessage('Quantity must be at least 1.', true);
    return;
  }

  try {
    await request(`/cart/${id}`, 'PATCH', { qty });
    await loadCart();
    showMessage('Cart updated.');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function removeCart(id) {
  try {
    await request(`/cart/${id}`, 'DELETE');
    await loadCart();
    showMessage('Product removed from cart.');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function checkout() {
  try {
    await request('/orders', 'POST');
    showMessage('Order placed successfully.');
    await loadCart();
    navigate('orders');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function loadOrders() {
  try {
    const result = await request('/orders');
    app.orders = result.data || [];

    const list = $('orders-list');
    if (!list) return;

    if (app.orders.length === 0) {
      list.innerHTML = '<p>You have no orders yet.</p>';
      return;
    }

    list.innerHTML = app.orders.map(order => `
      <article class="order-card">
        <h3>Order #${Number(order.id)}</h3>
        <p>Total: $${Number(order.total).toFixed(2)}</p>
        <p>Date: ${escapeHTML(order.created_at)}</p>
        <button onclick="viewOrder(${Number(order.id)})">
          View Details
        </button>
      </article>
    `).join('');
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function viewOrder(id) {
  try {
    const result = await request(`/orders/${id}`);
    const order = result.data || result;

    const items = order.items || [];

    $('order-details').innerHTML = `
      <h3>Order #${Number(order.id)}</h3>
      <p>Total: $${Number(order.total).toFixed(2)}</p>
      <h4>Items</h4>
      ${items.map(item => `
        <p>${escapeHTML(item.name || `Product #${item.product_id}`)}
        — Quantity: ${Number(item.qty)}</p>
      `).join('')}
    `;

    $('order-details').hidden = false;
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function loadAdmin() {
  if (!app.user || Number(app.user.is_admin) !== 1) {
    showMessage('Admin access required.', true);
    navigate('home');
    return;
  }

  try {
    const [productsResult, salesResult, categoriesResult] = await Promise.all([
      request('/catalog/products'),
      request('/admin/reports/sales'),
      request('/catalog/categories')
    ]);

    app.products = productsResult.data || [];
    app.categories = categoriesResult.data || [];

    const categorySelect = $('product-category');
    if (categorySelect) {
      categorySelect.innerHTML = app.categories.map(category => `
        <option value="${Number(category.id)}">
          ${escapeHTML(category.name)}
        </option>
      `).join('');
    }

    const list = $('admin-products');
    list.innerHTML = app.products.map(product => `
      <tr>
        <td>${Number(product.id)}</td>
        <td>${escapeHTML(product.name)}</td>
        <td>$${Number(product.price).toFixed(2)}</td>
        <td>${Number(product.stock)}</td>
        <td>
          <button onclick="editProduct(${Number(product.id)})">Edit</button>
          <button onclick="deleteProduct(${Number(product.id)})">Delete</button>
        </td>
      </tr>
    `).join('');

    const sales = salesResult.data || [];
    $('sales-revenue').textContent =
      Number(salesResult.revenue || 0).toFixed(2);

    $('sales-list').innerHTML = sales.map(sale => `
      <tr>
        <td>${Number(sale.order_id)}</td>
        <td>${Number(sale.user_id)}</td>
        <td>$${Number(sale.total).toFixed(2)}</td>
        <td>${escapeHTML(sale.created_at)}</td>
      </tr>
    `).join('');
  } catch (error) {
    showMessage(error.message, true);
  }
}

function editProduct(id) {
  const product = app.products.find(p => Number(p.id) === id);
  if (!product) return;

  $('product-id').value = product.id;
  $('product-category').value = product.category_id;
  $('product-name').value = product.name;
  $('product-price').value = product.price;
  $('product-stock').value = product.stock;

  $('save-product').textContent = 'Update Product';
}

async function saveProduct(event) {
  event.preventDefault();

  const id = $('product-id').value;

  const data = {
    category_id: Number($('product-category').value),
    name: $('product-name').value,
    price: Number($('product-price').value),
    stock: Number($('product-stock').value)
  };

  try {
    if (id) {
      await request(`/admin/products/${id}`, 'PUT', data);
      showMessage('Product updated.');
    } else {
      await request('/admin/products', 'POST', data);
      showMessage('Product added.');
    }

    $('product-form').reset();
    $('product-id').value = '';
    $('save-product').textContent = 'Add Product';

    await loadAdmin();
  } catch (error) {
    showMessage(error.message, true);
  }
}

async function deleteProduct(id) {
  if (!confirm('Are you sure you want to delete this product?')) return;

  try {
    await request(`/admin/products/${id}`, 'DELETE');
    showMessage('Product deleted.');
    await loadAdmin();
  } catch (error) {
    showMessage(error.message, true);
  }
}

document.addEventListener('DOMContentLoaded', async () => {
  await loadUser();
  await loadProducts();

  const currentView = location.hash.replace('#', '') || 'home';
  showView(currentView);
});