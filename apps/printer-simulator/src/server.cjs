const http = require('node:http');
const net = require('node:net');
const crypto = require('node:crypto');
const { describe } = require('./escpos.cjs');

const HTTP_PORT = Number(process.env.HTTP_PORT || 9101);
const PRINTER_PORT = Number(process.env.PRINTER_PORT || 9100);
const MAX_JOB_BYTES = 2_000_000;
const MAX_JOBS = 50;
const jobs = [];
let mode = 'online';
let printerServer;

function startPrinter() {
	if (printerServer) return;
	printerServer = net.createServer((socket) => {
		const chunks = [];
		let size = 0;
		socket.on('error', (error) => console.error('POS simulator client:', error.message));
		socket.on('data', (chunk) => {
			size += chunk.length;
			if (size > MAX_JOB_BYTES) {
				socket.destroy(new Error('Ticket trop volumineux.'));
				return;
			}
			chunks.push(chunk);
		});
		socket.on('end', () => {
			if (mode !== 'online' || size === 0) return;
			const bytes = Buffer.concat(chunks);
			jobs.unshift({
				id: crypto.randomUUID(),
				receivedAt: new Date().toISOString(),
				payload: bytes,
				byteLength: bytes.length,
				...describe(bytes),
			});
			if (jobs.length > MAX_JOBS) jobs.length = MAX_JOBS;
		});
	});
	printerServer.listen(PRINTER_PORT, '0.0.0.0');
	printerServer.on('error', (error) => console.error('POS simulator TCP:', error.message));
}

function stopPrinter() {
	if (!printerServer) return;
	const current = printerServer;
	printerServer = undefined;
	current.close();
}

function sendJson(response, status, value) {
	response.writeHead(status, { 'content-type': 'application/json; charset=utf-8', 'cache-control': 'no-store' });
	response.end(JSON.stringify(value));
}

const page = `<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Simulateur POS — Chez Léa</title><style>
:root{font:15px system-ui;color:#282624;background:#f4f1ed}body{margin:0}.shell{max-width:1150px;margin:auto;padding:24px}.top{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap}.brand{font-size:24px;font-weight:800;color:#7a2030}.controls{display:flex;gap:8px;flex-wrap:wrap}button{border:1px solid #b9b2aa;background:#fff;color:inherit;border-radius:8px;padding:10px 14px;font:inherit;cursor:pointer}button.active{background:#277c47;color:white;border-color:#277c47}button.warn.active{background:#a62a32;border-color:#a62a32}.hint{color:#68635d;margin:8px 0 20px}.layout{display:grid;grid-template-columns:minmax(230px,330px) minmax(0,1fr);gap:18px}.list,.preview{background:white;border:1px solid #ddd6ce;border-radius:12px;padding:16px}.job{display:block;width:100%;text-align:left;margin:0 0 8px}.job.selected{outline:2px solid #8a2938}.paper{margin:0 auto;background:white;color:#222;box-shadow:0 2px 16px #0002;max-width:100%;overflow:auto;padding:10px}.paper canvas{display:block;width:min(100%,576px);height:auto;image-rendering:pixelated;margin:auto}.empty{color:#777;text-align:center;padding:50px 10px}.meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;color:#68635d;font-size:13px;margin-bottom:12px}.state{font-weight:700}.online{color:#26783d}.offline{color:#a62a32}@media(max-width:680px){.shell{padding:14px}.layout{grid-template-columns:1fr}.list{order:2}.preview{order:1}}
</style><main class="shell"><header class="top"><div><div class="brand">CHEZ LÉA · Simulateur d’imprimante POS</div><div class="hint">ESC/POS réseau · port 9100 · tickets reçus par le serveur API</div></div><div class="controls"><button data-mode="online">Connectée</button><button data-mode="offline">Hors ligne</button><button data-mode="paper_out" class="warn">Papier épuisé</button></div></header><section class="layout"><aside class="list"><h2>Tickets reçus</h2><div id="jobs"></div></aside><section class="preview"><div id="meta" class="meta"></div><div id="paper" class="paper"><div class="empty">En attente d’un ticket…<br>Configurez caisse ou cuisine vers cette imprimante.</div></div></section></section></main><script>
let selected='';let current=[];let rendered='';const jobsEl=document.querySelector('#jobs');const paper=document.querySelector('#paper');const meta=document.querySelector('#meta');function renderJob(job){const bytes=Uint8Array.from(atob(job.bytes),c=>c.charCodeAt(0));const bands=[];for(let i=0;i+7<bytes.length;i++){if(bytes[i]!==29||bytes[i+1]!==118||bytes[i+2]!==48)continue;const stride=bytes[i+4]|bytes[i+5]<<8;const height=bytes[i+6]|bytes[i+7]<<8;const length=stride*height;if(!stride||!height||i+8+length>bytes.length)continue;bands.push({stride,height,data:bytes.slice(i+8,i+8+length)});i+=7+length}if(!bands.length){paper.innerHTML='<div class="empty">Ticket reçu, mais aucun bloc raster reconnu.</div>';return}const width=bands[0].stride*8;const height=bands.reduce((n,b)=>n+b.height,0);const canvas=document.createElement('canvas');canvas.width=width;canvas.height=height;const ctx=canvas.getContext('2d');const image=ctx.createImageData(width,height);let y=0;for(const b of bands){for(let row=0;row<b.height;row++){for(let x=0;x<width;x++){const bit=(b.data[row*b.stride+(x>>3)]>>(7-(x&7)))&1;const p=((y+row)*width+x)*4;const color=bit?0:255;image.data[p]=color;image.data[p+1]=color;image.data[p+2]=color;image.data[p+3]=255}}y+=b.height}ctx.putImageData(image,0,0);paper.replaceChildren(canvas)}function refresh(){fetch('/api/state').then(r=>r.json()).then(state=>{document.querySelectorAll('[data-mode]').forEach(b=>{b.classList.toggle('active',b.dataset.mode===state.mode);b.setAttribute('aria-pressed',b.dataset.mode===state.mode)});current=state.jobs;if(!current.some(j=>j.id===selected))selected=current[0]?.id||'';jobsEl.replaceChildren();for(const job of current){const button=document.createElement('button');button.className='job'+(job.id===selected?' selected':'');button.textContent=new Date(job.receivedAt).toLocaleString('fr-FR')+' · '+job.width+' px × '+job.height+' px'+(job.cut?' · coupe':'');button.onclick=()=>{selected=job.id;refresh()};jobsEl.append(button)}const job=current.find(j=>j.id===selected);if(job){meta.innerHTML='<span>Reçu le '+new Date(job.receivedAt).toLocaleString('fr-FR')+'</span><span>'+job.byteLength.toLocaleString('fr-FR')+' octets · '+job.rasterBands+' bande(s) · '+(job.cut?'découpe détectée':'sans découpe')+'</span>';if(rendered!==job.id){rendered=job.id;fetch('/api/jobs/'+job.id).then(r=>r.json()).then(renderJob)}}else{rendered='';meta.textContent='';paper.innerHTML='<div class="empty">En attente d’un ticket…<br>Configurez caisse ou cuisine vers cette imprimante.</div>'}}).catch(()=>{meta.textContent='Simulateur indisponible'})}document.querySelectorAll('[data-mode]').forEach(button=>button.onclick=()=>fetch('/api/mode',{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({mode:button.dataset.mode})}).then(refresh));refresh();setInterval(refresh,2500)
</script></html>`;

const httpServer = http.createServer((request, response) => {
	const url = new URL(request.url, 'http://localhost');
	if (request.method === 'GET' && url.pathname === '/') {
		response.writeHead(200, { 'content-type': 'text/html; charset=utf-8', 'cache-control': 'no-store' });
		response.end(page);
		return;
	}
	if (request.method === 'GET' && url.pathname === '/api/state') {
		sendJson(response, 200, {
			mode,
			jobs: jobs.map(({ payload, ...job }) => job),
		});
		return;
	}
	const jobMatch = request.method === 'GET' && url.pathname.match(/^\/api\/jobs\/([a-f\d-]+)$/i);
	if (jobMatch) {
		const job = jobs.find((candidate) => candidate.id === jobMatch[1]);
		if (!job) return sendJson(response, 404, { error: 'Ticket introuvable.' });
		return sendJson(response, 200, { ...job, bytes: job.payload.toString('base64') });
	}
	if (request.method === 'POST' && url.pathname === '/api/mode') {
		let body = '';
		request.on('data', (chunk) => { body += chunk; if (body.length > 1024) request.destroy(); });
		request.on('end', () => {
			try {
				const nextMode = JSON.parse(body).mode;
				if (!['online', 'offline', 'paper_out'].includes(nextMode)) return sendJson(response, 422, { error: 'État inconnu.' });
				mode = nextMode;
				if (mode === 'online') startPrinter(); else stopPrinter();
				return sendJson(response, 200, { mode });
			} catch {
				return sendJson(response, 400, { error: 'Requête invalide.' });
			}
		});
		return;
	}
	sendJson(response, 404, { error: 'Introuvable.' });
});

httpServer.listen(HTTP_PORT, '0.0.0.0', () => console.log(`POS simulator UI: :${HTTP_PORT}; TCP: :${PRINTER_PORT}`));
startPrinter();

