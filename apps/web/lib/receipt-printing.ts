function closeReceipt(target: Window | null) {
  try {
    target?.close();
  } catch {
    // A restricted printing window must not change the payment outcome.
  }
}

/** Reserve the receipt tab during the submit gesture, before the payment awaits. */
function preparePrintWindow(openWindow: () => Window | null, message: string) {
  let receiptWindow: Window | null = null;
  try {
    receiptWindow = openWindow();
    if (receiptWindow) {
      receiptWindow.opener = null;
      receiptWindow.document.title = "Préparation du reçu";
      receiptWindow.document.body.textContent = message;
    }
  } catch {
    closeReceipt(receiptWindow);
    receiptWindow = null;
  }
  return {
    complete(href?: string): boolean {
      const target = receiptWindow;
      receiptWindow = null;
      try {
        if (!target || target.closed) return false;
        if (!href) {
          closeReceipt(target);
          return false;
        }
        target.location.replace(href);
        return true;
      } catch {
        closeReceipt(target);
        return false;
      }
    },
  };
}

export function prepareReceiptPrint(
  openWindow: () => Window | null = () => window.open("", "_blank"),
) {
  const print = preparePrintWindow(
    openWindow,
    "Encaissement en cours. Le reçu s’ouvrira après confirmation.",
  );
  return {
    complete(id?: number): boolean {
      return print.complete(
        id !== undefined && Number.isSafeInteger(id) && id > 0
          ? `/caisse/recu/${id}`
          : undefined,
      );
    },
  };
}

export function prepareOrderPrint(
  openWindow: () => Window | null = () => window.open("", "_blank"),
) {
  const print = preparePrintWindow(
    openWindow,
    "Validation en cours. Les deux bons s’ouvriront après confirmation.",
  );
  return {
    complete(href?: string): boolean {
      return print.complete(
        href && /^\/orders\/bons\/[1-9]\d*\/[0-9a-f-]{36}$/i.test(href)
          ? href
          : undefined,
      );
    },
  };
}
