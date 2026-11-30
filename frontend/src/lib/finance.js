// Offline financial computations over IndexedDB data (mirror of FinanceService).
const INFLOW = new Set(['income', 'transfer_in'])

export function posted(txns) {
  return txns.filter((t) => t.status !== 'void' && !t.deleted_at)
}

export function balances(accounts, txns) {
  const move = {}
  for (const t of posted(txns)) move[t.account_id] = (move[t.account_id] || 0) + (INFLOW.has(t.type) ? 1 : -1) * Number(t.amount)
  return Object.fromEntries(accounts.map((a) => [a.id, Number(a.opening_balance || 0) + (move[a.id] || 0)]))
}

/** Income/expense totals (transfers excluded) for txns in a date window. */
export function totals(txns, { from, to } = {}) {
  let income = 0, expense = 0
  for (const t of posted(txns)) {
    if ((from && t.txn_date < from) || (to && t.txn_date > to)) continue
    if (t.type === 'income') income += Number(t.amount)
    else if (t.type === 'expense') expense += Number(t.amount)
  }
  return { income, expense, net: income - expense }
}

export function monthly(txns, months = 12) {
  const now = new Date()
  const keys = []
  for (let i = months - 1; i >= 0; i--) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    keys.push(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`)
  }
  const rows = Object.fromEntries(keys.map((k) => [k, { month: k, income: 0, expense: 0 }]))
  for (const t of posted(txns)) {
    const k = t.txn_date?.slice(0, 7)
    if (rows[k] && (t.type === 'income' || t.type === 'expense')) rows[k][t.type] += Number(t.amount)
  }
  return keys.map((k) => rows[k])
}

export function byCategory(txns, categories, type) {
  const names = Object.fromEntries(categories.map((c) => [c.id, c.name]))
  const sums = {}
  for (const t of posted(txns)) {
    if (t.type !== type) continue
    const n = names[t.category_id] || 'Uncategorised'
    sums[n] = (sums[n] || 0) + Number(t.amount)
  }
  return Object.entries(sums).map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value)
}

export function yearStart() {
  return `${new Date().getFullYear()}-01-01`
}
