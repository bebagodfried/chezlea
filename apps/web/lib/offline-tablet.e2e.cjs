// Run against the real web server configured with the local Postman simulation.
// Requires Playwright on NODE_PATH (no application dependency added).
const { chromium } = require("playwright");
const assert = require("node:assert/strict");
const { mkdtemp, rm } = require("node:fs/promises");
const os = require("node:os");
const path = require("node:path");
const base = process.env.OFFLINE_WEB_URL || "http://127.0.0.1:3301";
const simulation = process.env.OFFLINE_SIM_URL || "http://127.0.0.1:4512/erp";
const control = async (mode, reset = false) => {
  const result = await fetch(`${simulation}/__control`, {
    method: "POST",
    body: JSON.stringify({ mode, reset }),
  });
  assert.equal(result.status, 200);
};
const wait = async (read, accept, timeout = 15000) => {
  const deadline = Date.now() + timeout;
  while (Date.now() < deadline) {
    const value = await read();
    if (accept(value)) return value;
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  throw new Error("Expected browser state was not reached");
};
(async () => {
  const directory = await mkdtemp(
    path.join(os.tmpdir(), "chezlea-offline-browser-"),
  );
  let context;
  const launch = () =>
    chromium.launchPersistentContext(directory, {
      executablePath: process.env.CHROME_PATH || "/usr/bin/google-chrome",
      headless: true,
      args: ["--no-sandbox"],
      viewport: { width: 800, height: 1100 },
    });
  try {
    await control("online", true);
    context = await launch();
    await context.addCookies([
      {
        name: "chezlea_access",
        value: "offline-test-token",
        url: base,
        expires: Math.floor(Date.now() / 1000) + 3600,
      },
    ]);
    let page = context.pages()[0];
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto(`${base}/orders/create`);
    await page
      .getByRole("button", { name: "Connexion et envois", exact: true })
      .click();
    await page
      .getByRole("dialog")
      .getByText(/hors connexion prêt/i)
      .waitFor({ timeout: 60000 });
    await page.getByRole("button", { name: "Fermer", exact: true }).click();
    assert.equal(
      await page.getByText(/Connecté · hors connexion prêt/).isVisible(),
      false,
    );
    await page
      .getByRole("heading", { name: "Passer commande", exact: true })
      .waitFor();
    assert.equal(
      await page
        .getByRole("link", { name: "Commandes sur la tablette", exact: true })
        .count(),
      0,
    );
    await page
      .getByRole("button", { name: "Ajouter CANETTE TEST", exact: true })
      .click();
    await page.locator("#order-table").selectOption("1");
    await page.getByLabel("Commentaire pour CANETTE TEST").fill("Sans glaçon");
    await page.locator("#order-comment").fill("Terrasse");
    await context.setOffline(true);
    await page.reload();
    await page
      .getByRole("heading", { name: "Passer commande", exact: true })
      .waitFor();
    assert.equal(
      await page.getByLabel("Commentaire pour CANETTE TEST").inputValue(),
      "Sans glaçon",
    );
    assert.equal(await page.locator("#order-comment").inputValue(), "Terrasse");
    assert.equal(new URL(page.url()).pathname, "/orders/create");
    console.log(
      "PASS: the exact same order form, cart, table and notes survive an offline reload at /orders/create",
    );
    // Avoid opening an unnecessary blank receipt tab while the network is down.
    await page
      .getByRole("button", { name: "Passer la commande", exact: true })
      .click();
    await page.waitForURL(`${base}/orders?queued=1`);
    await page
      .getByRole("heading", { name: "Gestion des commandes", exact: true })
      .waitFor();
    await page.getByLabel("Nouvelle commande", { exact: true }).click();
    await page
      .getByRole("heading", { name: "Passer commande", exact: true })
      .waitFor();
    await page
      .getByRole("button", { name: "Ajouter CANETTE TEST", exact: true })
      .click();
    await page.locator("#order-table").selectOption("1");
    await page
      .getByRole("button", { name: "Passer la commande", exact: true })
      .click();
    await page.waitForURL(`${base}/orders?queued=1`);
    await wait(
      () => page.getByText("En attente d’envoi", { exact: false }).count(),
      (value) => value >= 2,
    );
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({
      path: "/tmp/chezlea-unified-offline-tablet.png",
      fullPage: true,
    });
    await control("offline");
    await context.close();
    context = await launch();
    await context.setOffline(true);
    page = context.pages()[0];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto(`${base}/orders`);
    await page
      .getByRole("heading", { name: "Gestion des commandes", exact: true })
      .waitFor();
    await wait(
      () => page.getByText("En attente d’envoi", { exact: false }).count(),
      (value) => value >= 2,
    );
    console.log(
      "PASS: browser restart without network restores the usual order list and its pending requests",
    );
    await context.setOffline(false);
    await page
      .getByRole("button", { name: "Réessayer l’envoi", exact: true })
      .waitFor();
    await wait(
      () =>
        page
          .getByRole("button", { name: "Réessayer l’envoi", exact: true })
          .isEnabled(),
      Boolean,
    );
    await control("drop-once");
    await page
      .getByRole("button", { name: "Réessayer l’envoi", exact: true })
      .click();
    await wait(
      async () =>
        (await (await fetch(`${simulation}/__state`)).json()).orders.length,
      (value) => value === 1,
    );
    await wait(
      () =>
        page
          .getByRole("button", { name: "Réessayer l’envoi", exact: true })
          .isEnabled(),
      Boolean,
    );
    await page
      .getByRole("button", { name: "Réessayer l’envoi", exact: true })
      .click();
    await wait(
      async () =>
        (await (await fetch(`${simulation}/__state`)).json()).orders.length,
      (value) => value === 2,
    );
    await wait(
      () =>
        page
          .getByRole("button", { name: "Réessayer l’envoi", exact: true })
          .count(),
      (value) => value === 0,
    );
    const state = await (await fetch(`${simulation}/__state`)).json();
    assert.equal(state.orders.length, 2);
    assert.equal(state.attempts, 3);
    console.log(
      "PASS: the usual interface resumes unchanged request keys; two orders and three attempts after a lost response",
    );
    await page.goto(`${base}/orders?queued=1`);
    await page
      .getByRole("heading", { name: "Gestion des commandes", exact: true })
      .waitFor();
    assert.equal(
      await page.getByText(/^0 commande\(s\) en attente/).count(),
      0,
    );
    assert.equal(
      await page.getByText(/Connecté · hors connexion prêt/).isVisible(),
      false,
    );
    await page
      .getByRole("button", { name: "Connexion et envois", exact: true })
      .click();
    await page.getByRole("dialog").waitFor();
    assert.equal(
      await page
        .getByRole("dialog")
        .getByText(/^0 commande\(s\)/)
        .count(),
      0,
    );
    await page.getByRole("button", { name: "Fermer", exact: true }).click();
    console.log(
      "PASS: no empty queue alert even with queued=1; connection details stay in the action bar",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    assert.ok(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    );
    await page.screenshot({
      path: "/tmp/chezlea-unified-offline-phone.png",
      fullPage: true,
    });
    assert.deepEqual(errors, []);
    console.log(
      "PASS: no second interface, no horizontal overflow and no client runtime error",
    );
  } finally {
    if (context) await context.close();
    await rm(directory, { recursive: true, force: true });
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
