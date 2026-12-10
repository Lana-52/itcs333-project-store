'use strict';

async function cartRequest(path, method = 'GET', data = null) {
  hideBanner();

  const options = { method };

  if (data !== null) {
    options.headers = {
      'Content-Type': 'application/json'
    };
    options.body = JSON.stringify(data);
  }

  try {
    const res = await apiFetch(path, options);

    if (!res) return null;

    const body = await res.json();

    if (res.status === 401) {
      showBanner('Please log in to access your cart.');
      return null;
    }

    if (!res.ok) {
      showBanner(body.error || 'Something went wrong.');
      return null;
    }

    return body;
  } catch (error) {
    showBanner('Unable to process the request.');
    return null;
  }
}

async function loadCart() {
  const body = await cartRequest('/api/cart');

  if (!body) return;

  const items = document.getElementById('cart-items');
  const empty = document.getElementById('empty-message');
  const total = document.getElementById('cart-total');

  items.innerHTML = '';

  empty.style.display = body.data.length === 0
    ? 'block'
    : 'none';

  body.data.forEach(item => {
    const row = document.createElement('tr');

    row.innerHTML = `
      <td>${Number(item.product_id)}</td>
      <td>$${Number(item.unit_price).toFixed(2)}</td>
      <td>
        <input type="number"
          id="qty-${Number(item.id)}"
          min="1"
          value="${Number(item.qty)}">
      </td>
      <td>$${Number(item.subtotal).toFixed(2)}</td>
      <td>
        <button type="button"
          onclick="updateCart(${Number(item.id)})">
          Update
        </button>
        <button type="button"
          onclick="removeCart(${Number(item.id)})">
          Remove
        </button>
      </td>
    `;

    items.appendChild(row);
  });

  total.textContent = Number(body.total).toFixed(2);
}

async function addToCart(event) {
  event.preventDefault();

  const productId = Number(
    document.getElementById('product-id').value
  );

  const qty = Number(
    document.getElementById('quantity').value
  );

  if (!Number.isInteger(productId) || productId < 1 ||
      !Number.isInteger(qty) || qty < 1) {
    showBanner('Enter a valid product ID and quantity.');
    return;
  }

  const result = await cartRequest('/api/cart', 'POST', {
    product_id: productId,
    qty: qty
  });

  if (result) {
    event.target.reset();
    await loadCart();
  }
}

async function updateCart(id) {
  const qty = Number(
    document.getElementById(`qty-${id}`).value
  );

  if (!Number.isInteger(qty) || qty < 1) {
    showBanner('Quantity must be at least 1.');
    return;
  }

  const result = await cartRequest(
    `/api/cart/${id}`,
    'PATCH',
    { qty: qty }
  );

  if (result) await loadCart();
}

async function removeCart(id) {
  const result = await cartRequest(
    `/api/cart/${id}`,
    'DELETE'
  );

  if (result) await loadCart();
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('add-form')
    .addEventListener('submit', addToCart);

  loadCart();
});
