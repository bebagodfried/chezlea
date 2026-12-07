const http = require('node:http');
http.createServer(async (req, res) => {
  let mode = await pm.state.get('offline-orders.mode') || 'online';
  const orders = new Map(await pm.state.get('offline-orders.records') || []);
  let attempts = await pm.state.get('offline-orders.attempts') || 0;
  const persist = async () => {
    await pm.state.set('offline-orders.mode', mode);
    await pm.state.set('offline-orders.records', [...orders.entries()]);
    await pm.state.set('offline-orders.attempts', attempts);
  };
  const path = req.url.split('?')[0];
  const reply = (status, data) => { res.writeHead(status, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(data)); };
  let raw = req.body;
  if (raw === undefined) { raw = ''; for await (const chunk of req) raw += chunk; }
  const inputBody = () => typeof raw === 'string' ? JSON.parse(raw) : raw;
  if (path === '/__control' && req.method === 'POST') { const input = inputBody(); mode = input.mode; if (input.reset) { orders.clear(); attempts = 0; } await persist(); return reply(200, { mode }); }
  if (path === '/__state') return reply(200, { mode, attempts, orders: [...orders.values()] });
  if (mode === 'offline') return reply(503, { message: 'Simulated power outage' });
  if (path === '/api/v1/auth/user') return reply(200, { id: 7, username: 'serveur.test', firstname: 'Serveur', lastname: 'Test', active: true, roles: ['serveur'], permissions: [], email_verified_at: '2026-12-07T00:00:00Z' });
  if (path === '/api/v1/articles') return reply(200, [{ id: 1, name: 'CANETTE TEST', price: 500, active: true, familly_id: 1, stock: 10, unit: 'canette', description: 'Boisson de recette' }]);
  if (path === '/api/v1/families') return reply(200, [{ id: 1, name: 'Boissons', active: true }]);
  if (path === '/api/v1/tables') return reply(200, [{ id: 1, label: 'Table test', active: true }]);
  if (path === '/api/v1/orders' && req.method === 'POST') {
    attempts++;
    const input = inputBody();
    if (!orders.has(input.cle_idempotence)) {
      const id = orders.size + 1;
      orders.set(input.cle_idempotence, { id, key: input.cle_idempotence, server_id: 7, table_id: input.table_id, table: 'Table test', type: input.type, status: 'pending', total: input.items.reduce((total, item) => total + item.quantity * 500, 0), items: input.items.map((item, index) => ({...item, id:index + 1, price:500, name:'CANETTE TEST', status:'pending'})), preparations: [{ id, numero: 1, print_key: '01234567-89ab-4cde-8fab-0123456789ab' }] });
    }
    if (mode === 'drop-once') { mode = 'online'; await persist(); return req.socket.destroy(); }
    await persist();
    return reply(200, orders.get(input.cle_idempotence));
  }
  if (path === '/api/v1/orders' && req.method === 'GET') return reply(200, [...orders.values()]);
  return reply(501, { message: 'Outside offline ordering simulation contract' });
}).listen(process.env.PORT);
