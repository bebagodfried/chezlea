export function cartTotals(
  items: { price: number; quantity: number }[],
): { itemCount: number; total: number } {
  let itemCount = 0;
  let total = 0;
  for (const item of items) {
    itemCount += item.quantity;
    total += item.price * item.quantity;
  }
  return { itemCount, total };
}
