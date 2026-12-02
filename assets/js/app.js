/**
 * VaultFlow E-Wallet Management System - Vanilla JS Interactions & Theme Manager
 */

function applyTheme(theme) {
  const safeTheme = theme === 'dark' ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', safeTheme);
  localStorage.setItem('vaultflow_theme', safeTheme);
  const label = document.getElementById('themeToggleLabel');
  if (label) {
    label.textContent = safeTheme === 'dark' ? 'Light' : 'Dark';
  }
}

function toggleTheme() {
  const current = document.documentElement.getAttribute('data-theme') || 'light';
  applyTheme(current === 'dark' ? 'light' : 'dark');
}

function toggleSidebar(open) {
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.getElementById('sidebarOverlay');
  if (!sidebar || !overlay) return;
  sidebar.classList.toggle('open', open);
  overlay.classList.toggle('open', open);
}

document.addEventListener('DOMContentLoaded', () => {
  applyTheme(localStorage.getItem('vaultflow_theme') || 'light');

  document.querySelectorAll('[data-auto-dismiss="true"]').forEach((el) => {
    setTimeout(() => {
      el.style.transition = 'opacity 0.3s ease';
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 320);
    }, 6000);
  });

  initBalanceToggle();
  initQuickAmountChips();
});

function initBalanceToggle() {
  const btn = document.getElementById('balanceToggleBtn');
  const amountEl = document.getElementById('walletBalanceValue');
  if (!btn || !amountEl) return;

  const realValue = amountEl.dataset.realValue || amountEl.textContent;
  const labelEl = btn.querySelector('[data-toggle-label]');
  let hidden = localStorage.getItem('ewallet_hide_balance') === '1';

  const render = () => {
    amountEl.textContent = hidden ? '••••••' : realValue;
    if (labelEl) labelEl.textContent = hidden ? 'Show' : 'Hide';
  };

  render();

  btn.addEventListener('click', () => {
    hidden = !hidden;
    localStorage.setItem('ewallet_hide_balance', hidden ? '1' : '0');
    render();
  });
}

function initQuickAmountChips() {
  const input = document.getElementById('amountInput');
  const chips = document.querySelectorAll('.chip-btn[data-amount]');
  if (!input || chips.length === 0) return;

  chips.forEach((chip) => {
    chip.addEventListener('click', () => {
      chips.forEach((c) => c.classList.remove('selected'));
      chip.classList.add('selected');
      input.value = chip.dataset.amount;
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });
}

let pendingConfirmAction = null;

function openConfirmModal({ title, htmlBody, confirmText = 'Confirm', confirmClass = 'btn-primary', onConfirm }) {
  const modal = document.getElementById('confirmModal');
  const titleEl = document.getElementById('confirmModalTitle');
  const bodyEl = document.getElementById('confirmModalBody');
  const submitBtn = document.getElementById('confirmModalSubmit');
  if (!modal || !titleEl || !bodyEl || !submitBtn) return;

  titleEl.textContent = title;
  bodyEl.innerHTML = htmlBody;
  submitBtn.textContent = confirmText;
  submitBtn.className = 'btn ' + confirmClass;
  submitBtn.disabled = false;

  pendingConfirmAction = onConfirm;
  modal.hidden = false;

  submitBtn.onclick = () => {
    if (typeof pendingConfirmAction === 'function') {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Processing...';
      pendingConfirmAction();
    }
  };
}

function closeConfirmModal() {
  const modal = document.getElementById('confirmModal');
  if (modal) modal.hidden = true;
  pendingConfirmAction = null;
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    closeConfirmModal();
    closeReceiptModal();
  }
});

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function formatInr(num) {
  return '₹' + Number(num || 0).toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

// Alias preserved for any inline callers
const formatUsd = formatInr;

// ==========================================================================
// Transaction Receipt Modal, Print & PNG Download
// ==========================================================================
let currentReceiptData = null;

function openReceiptFromRow(rowEl) {
  if (!rowEl || !rowEl.dataset.tx) return;
  try {
    const tx = JSON.parse(rowEl.dataset.tx);
    openTransactionReceipt(tx);
  } catch (err) {
    console.error('Unable to parse transaction receipt payload:', err);
  }
}

function openTransactionReceipt(tx) {
  currentReceiptData = tx;
  const modal = document.getElementById('receiptModal');
  if (!modal) return;

  document.getElementById('rcptRef').textContent = tx.reference_id || '—';
  document.getElementById('rcptAmount').textContent = (tx.sign || '') + formatInr(tx.amount);
  document.getElementById('rcptAmount').className = 'receipt-amount ' + (tx.is_credit ? 'amt-credit' : 'amt-debit');
  document.getElementById('rcptStatus').textContent = (tx.status || 'completed').toUpperCase();
  document.getElementById('rcptType').textContent = (tx.type || 'transfer').toUpperCase();
  document.getElementById('rcptMethod').textContent = (tx.payment_method || 'p2p').toUpperCase();
  document.getElementById('rcptSender').textContent = tx.sender || '—';
  document.getElementById('rcptReceiver').textContent = tx.receiver || '—';
  document.getElementById('rcptDate').textContent = tx.date || '—';
  document.getElementById('rcptNote').textContent = tx.note || '—';

  const base = window.APP_BASE_PATH || '/';
  const pdfLink = document.getElementById('rcptPdfLink');
  if (pdfLink) {
    pdfLink.href = base + 'receipt-pdf.php?ref=' + encodeURIComponent(tx.reference_id || '');
  }
  const complaintLink = document.getElementById('rcptComplaintLink');
  if (complaintLink) {
    complaintLink.href = base + 'customer/complaints.php?ref=' + encodeURIComponent(tx.reference_id || '');
  }

  modal.hidden = false;
}

function closeReceiptModal() {
  const modal = document.getElementById('receiptModal');
  if (modal) modal.hidden = true;
}

function printTransactionReceipt() {
  if (!currentReceiptData) return;
  document.body.classList.add('printing-receipt');
  window.print();
  setTimeout(() => {
    document.body.classList.remove('printing-receipt');
  }, 500);
}

function downloadTransactionReceipt() {
  if (!currentReceiptData) return;
  const tx = currentReceiptData;

  const canvas = document.createElement('canvas');
  canvas.width = 820;
  canvas.height = 960;
  const ctx = canvas.getContext('2d');

  // Background
  ctx.fillStyle = '#F5F7FA';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  // Outer card
  ctx.fillStyle = '#FFFFFF';
  ctx.strokeStyle = '#E2E8F0';
  ctx.lineWidth = 2;
  ctx.beginPath();
  ctx.roundRect(40, 40, 740, 880, 22);
  ctx.fill();
  ctx.stroke();

  // Header band
  ctx.fillStyle = '#142B4A';
  ctx.beginPath();
  ctx.roundRect(40, 40, 740, 145, [22, 22, 0, 0]);
  ctx.fill();

  ctx.fillStyle = '#FFFFFF';
  ctx.font = 'bold 30px Segoe UI, Arial, sans-serif';
  ctx.fillText('VaultFlow E-Wallet', 82, 102);

  ctx.fillStyle = '#A7F3D0';
  ctx.font = '600 17px Segoe UI, Arial, sans-serif';
  ctx.fillText('OFFICIAL TRANSACTION RECEIPT (SIMULATED)', 82, 138);

  // Amount block
  ctx.fillStyle = '#64748B';
  ctx.font = '600 15px Segoe UI, Arial, sans-serif';
  ctx.fillText('TRANSACTION AMOUNT', 82, 236);

  ctx.fillStyle = tx.is_credit ? '#16A36A' : '#142B4A';
  ctx.font = 'bold 44px Segoe UI, Arial, sans-serif';
  ctx.fillText((tx.sign || '') + formatInr(tx.amount), 82, 290);

  // Status badge
  ctx.fillStyle = '#E8F8F0';
  ctx.beginPath();
  ctx.roundRect(575, 245, 165, 42, 21);
  ctx.fill();
  ctx.fillStyle = '#128556';
  ctx.font = 'bold 16px Segoe UI, Arial, sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText((tx.status || 'COMPLETED').toUpperCase(), 657, 272);
  ctx.textAlign = 'left';

  // Divider
  ctx.strokeStyle = '#E2E8F0';
  ctx.lineWidth = 1.5;
  ctx.beginPath();
  ctx.moveTo(82, 330);
  ctx.lineTo(738, 330);
  ctx.stroke();

  const rows = [
    ['Reference ID', tx.reference_id || '—'],
    ['Transaction Type', (tx.type || 'transfer').toUpperCase()],
    ['Payment Method', (tx.payment_method || 'p2p').toUpperCase()],
    ['Sender / Source', tx.sender || '—'],
    ['Receiver / Target', tx.receiver || '—'],
    ['Date & Time', tx.date || '—'],
    ['Note / Remarks', tx.note || '—'],
  ];

  let y = 390;
  rows.forEach(([label, val]) => {
    ctx.fillStyle = '#64748B';
    ctx.font = '600 17px Segoe UI, Arial, sans-serif';
    ctx.fillText(label, 82, y);

    ctx.fillStyle = '#1E293B';
    ctx.font = '600 18px Segoe UI, Arial, sans-serif';
    ctx.textAlign = 'right';
    const textVal = String(val).length > 36 ? String(val).slice(0, 33) + '...' : String(val);
    ctx.fillText(textVal, 738, y);
    ctx.textAlign = 'left';

    ctx.strokeStyle = '#F1F5F9';
    ctx.beginPath();
    ctx.moveTo(82, y + 22);
    ctx.lineTo(738, y + 22);
    ctx.stroke();
    y += 66;
  });

  // Footer note
  ctx.fillStyle = '#64748B';
  ctx.font = '14px Segoe UI, Arial, sans-serif';
  ctx.fillText('Generated by VaultFlow E-Wallet System · Simulated Academic Prototype', 82, 875);

  const link = document.createElement('a');
  link.download = 'VaultFlow-Receipt-' + (tx.reference_id || 'TXN') + '.png';
  link.href = canvas.toDataURL('image/png');
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}
