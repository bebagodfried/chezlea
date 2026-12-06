/** Reserve the receipt tab during the submit gesture, before the payment awaits. */
export function prepareReceiptPrint(
  openWindow: () => Window | null = () => window.open("", "_blank"),
) {
  let receiptWindow: Window | null = null;
  try {
    receiptWindow = openWindow();
    if (receiptWindow) {
      receiptWindow.opener = null;
      receiptWindow.document.title = "Préparation du reçu";
      receiptWindow.document.body.textContent =
        "Encaissement en cours. Le reçu s’ouvrira après confirmation.";
    }
  } catch {
    receiptWindow?.close();
    receiptWindow = null;
  }
  return {
    complete(id?: number): boolean {
      const target = receiptWindow;
      receiptWindow = null;
      if (!target || target.closed) return false;
      try {
        if (id === undefined || !Number.isSafeInteger(id) || id <= 0) {
          target.close();
          return false;
        }
        target.location.replace(`/caisse/recu/${id}`);
        return true;
      } catch {
        target.close();
        return false;
      }
    },
  };
}
