<?php
/**
 * ============================================================================
 * GRAFICO ALBA / TRAMONTO - grafico_alba_tramonto_display.php
 * Versione: 1.3 - 2026-12-13
 *   - 1.3: "<- Tabella" da' subito un segnale (Caricamento...) e, se si
 *          arriva dalla tabella, torna con history.back() (pagina gia'
 *          in memoria, niente nuove query); altrimenti la ricarica
 *   - 1.2: "ora solare (UTC+1)" nella riga info; mesi compressi (meta'
 *          spazio); fix etichette mesi nascoste alla prima apertura
 *          (la barra di scorrimento riduce l'altezza dopo il primo disegno)
 *   - 1.1: query senza data_giorno (colonna non presente nel DB)
 *   - 1.0: prima versione
 * ============================================================================
 * Si apre DENTRO l'iframe della tabella in home (index.php), dal riquadro
 * orari della riga "Alba / Tramonto" di tabella_home_display.php.
 * "<- Tabella" torna a tabella_home_display.php nello stesso iframe.
 *
 * Mostra un anno centrato su oggi (6 mesi prima, 6 dopo), scorrevole:
 * dito su telefono, trascinamento o rotella su PC. Sole sul giorno di oggi.
 *
 *  - Modalita' "Ore":   alba e tramonto, SEMPRE in ora solare (UTC+1)
 *  - Modalita' "Gradi": altezza del sole a mezzogiorno (e angolo zenitale),
 *                       azimut di tramonto e alba da nord, con punti cardinali
 *
 * Dati: tabella solar_data_siena (alba_utc, tramonto_utc per giorno_anno),
 *       letta con $pdo_lettura. Se un giorno_anno compare piu' volte
 *       si usa la prima riga trovata.
 * Altezza e azimut: calcolati in JS dalla declinazione, con la stessa
 *       formula di calculateSolarRadiationTheoretical() in astro_helper.php.
 *
 * Solo caratteri ASCII.
 */

ini_set('display_errors', 0);
error_reporting(0);
header('Cache-Control: no-store, max-age=0');

require_once __DIR__ . '/../envelop_lettura.php';

// ---------------------------------------------------------------------------
// DATI: minuti in ora solare (UTC + 60) indicizzati per giorno_anno (1..366)
// ---------------------------------------------------------------------------
function minutiSolari($t) {
    if ($t === null || !preg_match('/^(\d{1,2}):(\d{2})/', (string)$t, $m)) return null;
    return ((int)$m[1] * 60 + (int)$m[2] + 60) % 1440;
}

$giorni = [];
$errore = '';
try {
    $db = $pdo_lettura ?? ($pdo ?? null);
    if (!$db) throw new Exception('Connessione DB non disponibile');
    $st = $db->query("SELECT giorno_anno, alba_utc, tramonto_utc
                        FROM solar_data_siena
                       ORDER BY giorno_anno");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $g = (int)$r['giorno_anno'];
        if ($g < 1 || $g > 366 || isset($giorni[$g])) continue;   // tiene la prima riga
        $a = minutiSolari($r['alba_utc']);
        $t = minutiSolari($r['tramonto_utc']);
        if ($a === null || $t === null) continue;
        $giorni[$g] = [$a, $t];
    }
} catch (Exception $e) {
    $errore = $e->getMessage();
}

// Array continuo 1..365 (366 se presente): un buco prende il giorno precedente
$serie = [];
$ultimo = null;
$max = isset($giorni[366]) ? 366 : 365;
for ($g = 1; $g <= $max; $g++) {
    if (isset($giorni[$g])) $ultimo = $giorni[$g];
    $serie[] = $ultimo;
}
// buchi iniziali: prendono il primo valore valido
$primo = null;
foreach ($serie as $v) { if ($v !== null) { $primo = $v; break; } }
foreach ($serie as $i => $v) { if ($v === null) $serie[$i] = $primo; }

if ($primo === null && $errore === '') $errore = 'Nessun dato in solar_data_siena';

$oggi = new DateTime('now', new DateTimeZone('Europe/Rome'));
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Alba e tramonto - Simignano</title>
<style>
    * { box-sizing: border-box; }
    html, body { margin: 0; height: 100%; background: #fff; font-family: Arial, sans-serif; color: #222; }
    #vGr { height: 100%; display: flex; flex-direction: column; }
    .bar { display: flex; align-items: center; gap: 6px; padding: 4px 6px; border-bottom: 1px solid #ccc; min-height: 38px; flex: none; }
    .bar button { font: inherit; font-size: 12px; padding: 4px 9px; border: 1px solid #777; border-radius: 12px; background: #fff; cursor: pointer; flex: none; }
    .bar button:hover { background: #eee; }
    #info { flex: 1; font-size: 12px; line-height: 1.2; text-align: center; min-width: 0; }
    #info b.a { color: #d98200; }
    #info b.t { color: #FF4500; }
    .plot { flex: 1; position: relative; display: flex; min-height: 0; }
    #ax { flex: none; width: 40px; background: #fff; z-index: 2; border-right: 1px solid #ccc; }
    #sc { flex: 1; overflow-x: auto; overflow-y: hidden; cursor: grab; scrollbar-width: thin; touch-action: pan-x; min-width: 0; }
    #sc.drag { cursor: grabbing; }
    #sc svg { display: block; }
    #lbl span { position: absolute; left: 72px; font-size: 10px; font-weight: bold; background: rgba(255,255,255,.8); padding: 0 3px; pointer-events: none; z-index: 3; }
    svg text { font-family: Arial, sans-serif; }
    .utc { display: none; }
    @media (min-width: 500px) { .utc { display: inline; } }
    .errore { font-size: 13px; color: #c00; padding: 10px; }
    @media (min-width: 768px) {
        #info { font-size: 14px; }
        .bar button { font-size: 13px; }
    }
</style>
</head>
<body>
<?php if ($errore !== ''): ?>
<div class="errore">Errore: <?= htmlspecialchars($errore) ?>
    <br><a href="tabella_home_display.php">&#8592; Tabella</a></div>
<?php else: ?>
<div id="vGr">
    <div class="bar">
        <button id="bBack">&#8592; Tabella</button>
        <div id="info"></div>
        <button id="bMode">Gradi</button>
        <button id="bOggi">Oggi</button>
    </div>
    <div class="plot">
        <svg id="ax"></svg>
        <div id="sc"><svg id="ch"></svg></div>
        <div id="lbl"></div>
    </div>
</div>
<script>
const D=<?= json_encode($serie) ?>;          // [alba, tramonto] in minuti, ora solare
const OGGI=[<?= (int)$oggi->format('Y') ?>,<?= (int)$oggi->format('n') ?>,<?= (int)$oggi->format('j') ?>];
{

const MESI=['gen','feb','mar','apr','mag','giu','lug','ago','set','ott','nov','dic'];
const GG=['dom','lun','mar','mer','gio','ven','sab'];
const hm=m=>String(Math.floor(m/60)).padStart(2,'0')+':'+String(m%60).padStart(2,'0');
const doy=d=>Math.round((Date.UTC(d.getFullYear(),d.getMonth(),d.getDate())-Date.UTC(d.getFullYear(),0,1))/864e5)+1;
const sun=d=>D[Math.min(doy(d),D.length)-1];
const today=new Date(OGGI[0],OGGI[1]-1,OGGI[2]);
const N=367,T0=183;
const days=Array.from({length:N},(_,i)=>new Date(today.getFullYear(),today.getMonth(),today.getDate()-T0+i));
const sc=document.getElementById('sc'),ch=document.getElementById('ch'),ax=document.getElementById('ax'),info=document.getElementById('info');
const LAT=43.2924*Math.PI/180;
const decl=n=>0.409*Math.sin(2*Math.PI*n/365-1.39); // stessa formula di calculateSolarRadiationTheoretical() in astro_helper.php
const deg=d=>{const n=Math.min(doy(d),365),de=decl(n);return [90-43.2924+de*180/Math.PI,Math.acos(Math.sin(de)/Math.cos(LAT))*180/Math.PI];};
const RO=['N','NE','E','SE','S','SO','O','NO'],rosa=v=>RO[Math.round(((v%360)+360)%360/45)%8];
const f1=v=>v.toFixed(1).replace('.',',');
let mode='ore';
const R={ore:{T:[990,1200],A:[270,480],st:30,lb:60,fmt:hm,v:d=>{const x=sun(d);return [x[1],x[0]];}},
         gradi:{T:[15,75],A:[230,310],Z:[50,130],st:10,lb:20,fmt:v=>v+'\u00b0',v:d=>{const x=deg(d);return [x[0],360-x[1],x[1]];}}};
const CT=()=>mode==='ore'?['#FF4500','#FFA500']:['#c62828','#FF4500','#FFA500'];
let G=null,sel=null,ppd=4;
function geo(){const H=sc.clientHeight,ma=18,gap=mode==='ore'?30:24,g3=8,n=mode==='ore'?2:3,ph=(H-ma-gap-(n-1-1)*g3)/n;return{H,ph,y1:0,y2:ph+gap,y3:2*ph+gap+g3,ma,gap};}
function yZ(m,g){const Z=R.gradi.Z;return g.y3+(Z[1]-m)/(Z[1]-Z[0])*g.ph}
function yT(m,g){const T=R[mode].T;return g.y1+(T[1]-m)/(T[1]-T[0])*g.ph}
function yA(m,g){const A=R[mode].A;return g.y2+(A[1]-m)/(A[1]-A[0])*g.ph}
const xi=i=>(i+.5)*ppd;
function draw(){
  const g=G=geo(),W=sc.clientWidth;
  const cDay=(sc.scrollLeft+W/2)/ppd;
  ppd=Math.max(1.5,W/200);   // circa 200 giorni visibili
  const w=N*ppd;
  ch.setAttribute('width',w);ch.setAttribute('height',g.H);
  let s='';
  // sfondi
  const M=R[mode],V=days.map(M.v),ore=mode==='ore';
  if(ore)s+=`<rect x="0" y="0" width="${w}" height="${g.y2+g.ph}" fill="#fff4c8"/>`;
  if(ore)s+=`<rect x="0" y="${g.y2}" width="${w}" height="${g.ph}" fill="#dfe6f2"/>`;
  else [0,g.y2,g.y3].forEach(y=>s+=`<rect x="0" y="${y}" width="${w}" height="${g.ph}" fill="#fffaf0"/>`);
  const C=CT(),pZ=ore?null:days.map((d,i)=>`${xi(i).toFixed(1)},${yZ(V[i][2],g).toFixed(1)}`);
  if(!ore)for(let m=50;m<=130;m+=10)s+=`<line x1="0" x2="${w}" y1="${yZ(m,g)}" y2="${yZ(m,g)}" stroke="#000" stroke-opacity="${(m-50)%20?.06:.13}"/>`;
  const pT=days.map((d,i)=>`${xi(i).toFixed(1)},${yT(V[i][0],g).toFixed(1)}`),pA=days.map((d,i)=>`${xi(i).toFixed(1)},${yA(V[i][1],g).toFixed(1)}`);
  if(ore){s+=`<path d="M0,0 L${pT.join(' L')} L${w},0Z" fill="#dfe6f2"/>`;
  s+=`<path d="M0,${g.y2} L${pA.join(' L')} L${w},${g.y2}Z" fill="#fff4c8"/>`;}
  // griglia orizzontale
  for(let m=M.T[0];m<=M.T[1];m+=M.st)s+=`<line x1="0" x2="${w}" y1="${yT(m,g)}" y2="${yT(m,g)}" stroke="#000" stroke-opacity="${(m-M.T[0])%M.lb?.06:.13}"/>`;
  for(let m=M.A[0];m<=M.A[1];m+=M.st)s+=`<line x1="0" x2="${w}" y1="${yA(m,g)}" y2="${yA(m,g)}" stroke="#000" stroke-opacity="${(m-M.A[0])%M.lb?.06:.13}"/>`;
  // mesi
  days.forEach((d,i)=>{if(d.getDate()===1){const x=i*ppd;s+=`<line x1="${x}" x2="${x}" y1="0" y2="${g.H}" stroke="#000" stroke-opacity=".18"/>`;
    s+=`<text x="${x+15*ppd}" y="${g.H-5}" font-size="11" text-anchor="middle" fill="#444">${MESI[d.getMonth()]}${d.getMonth()===0?' '+d.getFullYear():''}</text>`;}});
  s+=`<line x1="0" x2="${w}" y1="${g.H-g.ma}" y2="${g.H-g.ma}" stroke="#999"/>`;
  // curve
  s+=`<polyline points="${pT.join(' ')}" fill="none" stroke="${C[0]}" stroke-width="2"/>`;
  s+=`<polyline points="${pA.join(' ')}" fill="none" stroke="${C[1]}" stroke-width="2"/>`;
  if(!ore){s+=`<line x1="0" x2="${w}" y1="${yA(270,g)}" y2="${yA(270,g)}" stroke="#555" stroke-dasharray="4 3"/><line x1="0" x2="${w}" y1="${yZ(90,g)}" y2="${yZ(90,g)}" stroke="#555" stroke-dasharray="4 3"/>`;}
  if(!ore)s+=`<polyline points="${pZ.join(' ')}" fill="none" stroke="${C[2]}" stroke-width="2"/>`;
  // oggi + sole
  const xt=xi(T0);
  s+=`<line x1="${xt}" x2="${xt}" y1="0" y2="${g.H-g.ma}" stroke="#c62828" stroke-dasharray="3 3"/>`;
  s+=`<circle cx="${xt}" cy="${yT(V[T0][0],g)}" r="4" fill="${C[0]}" stroke="#fff"/><circle cx="${xt}" cy="${yA(V[T0][1],g)}" r="4" fill="${C[1]}" stroke="#fff"/>`+(ore?'':`<circle cx="${xt}" cy="${yZ(V[T0][2],g)}" r="4" fill="${C[2]}" stroke="#fff"/>`);
  const sy=g.ph+g.gap/2;let rays='';
  for(let k=0;k<8;k++){const a=k*Math.PI/4;rays+=`<line x1="${xt+Math.cos(a)*9}" y1="${sy+Math.sin(a)*9}" x2="${xt+Math.cos(a)*13}" y2="${sy+Math.sin(a)*13}"/>`;}
  s+=`<g stroke="#f57c00" stroke-width="2" stroke-linecap="round">${rays}</g><circle cx="${xt}" cy="${sy}" r="6.5" fill="#ffc107" stroke="#f57c00" stroke-width="1.5"/>`;
  s+=`<text x="${xt+16}" y="${sy+4}" font-size="11" font-weight="bold" fill="#c62828">oggi</text>`;
  s+=`<g id="cur"></g>`;
  ch.innerHTML=s;
  // asse fisso
  const AW=ore?40:66;ax.style.width=AW+'px';ax.setAttribute('width',AW);
  let a=`<rect width="${AW}" height="${g.H}" fill="#fff"/>`;
  const lab=(y,t,c)=>ore?`<text x="${AW-4}" y="${y}" font-size="10" text-anchor="end" fill="#444">${t}</text>`:`<text x="4" y="${y}" font-size="10" fill="#444">${t}</text>`+(c?`<text x="${AW-4}" y="${y}" font-size="10" text-anchor="end" font-weight="bold" fill="#666">${c}</text>`:'');
  for(let m=M.T[0]+(ore?30:5);m<=M.T[1];m+=M.lb)a+=lab(Math.max(10,yT(m,g)+4),M.fmt(m));
  for(let m=M.A[0]+(ore?30:10);m<=M.A[1];m+=M.lb)a+=lab(yA(m,g)+4,M.fmt(m),ore?'':rosa(m));
  if(!ore)for(let m=60;m<=130;m+=20)a+=lab(yZ(m,g)+4,m+'\u00b0',rosa(m));
  document.getElementById('lbl').innerHTML=ore?'':[['Altezza a mezzogiorno',0,C[0]],['Azimut tramonto',g.y2,C[1]],['Azimut alba',g.y3,C[2]]].map(([t,y,c])=>`<span style="top:${y+1}px;color:${c}">${t}</span>`).join('');
  a+=!ore?'':`<text x="4" y="${g.ph+g.gap/2-3}" font-size="9" font-weight="bold" fill="#FF4500">Tram.</text><text x="4" y="${g.ph+g.gap/2+9}" font-size="9" font-weight="bold" fill="#d98200">Alba</text>`
     ;
  ax.setAttribute('height',g.H);ax.innerHTML=a;
  // la barra di scorrimento compare dopo il primo disegno e riduce l'altezza: ridisegna
  if(sc.clientHeight!==g.H){draw();return;}
  cursor(sel);
  return cDay;
}
function center(i){sc.scrollLeft=xi(i)-sc.clientWidth/2;}
function show(i){
  const d=days[i],v=sun(d),L=v[1]-v[0],rel=i-T0,q=deg(d);
  info.innerHTML=`${GG[d.getDay()]} ${d.getDate()} ${MESI[d.getMonth()]}${rel?` <span style="color:#888">(${rel>0?'+':''}${rel} gg)</span>`:' <b style="color:#c62828">oggi</b>'}<br>${mode==='ore'?`alba <b class="a">${hm(v[0])}</b> &middot; tramonto <b class="t">${hm(v[1])}</b> &middot; luce ${Math.floor(L/60)}h${String(L%60).padStart(2,'0')} &middot; ora solare<span class="utc"> (UTC+1)</span>`
   :`alt. 12h <b class="t">${f1(q[0])}&deg;</b> (zenit ${f1(90-q[0])}&deg;) &middot; az. alba <b class="a">${Math.round(q[1])}&deg; ${rosa(q[1])}</b> / tram. <b class="t">${Math.round(360-q[1])}&deg; ${rosa(360-q[1])}</b>`}`;
}
function cursor(i){
  const c=document.getElementById('cur');if(!c)return;
  if(i==null||i===T0){c.innerHTML='';show(i==null?T0:i);return;}
  const x=xi(i),v=R[mode].v(days[i]),g=G;
  c.innerHTML=`<line x1="${x}" x2="${x}" y1="0" y2="${g.H-g.ma}" stroke="#333" stroke-opacity=".5"/><circle cx="${x}" cy="${yT(v[0],g)}" r="3.5" fill="#333"/><circle cx="${x}" cy="${yA(v[1],g)}" r="3.5" fill="#333"/>${mode==='ore'?'':`<circle cx="${x}" cy="${yZ(v[2],g)}" r="3.5" fill="#333"/>`}`;
  show(i);
}
const dayAt=e=>{const r=ch.getBoundingClientRect();return Math.max(0,Math.min(N-1,Math.floor((e.clientX-r.left)/ppd)));};
// trascinamento col mouse
let drag=null,moved=false;
sc.addEventListener('pointerdown',e=>{if(e.pointerType!=='mouse')return;drag={x:e.clientX,l:sc.scrollLeft};moved=false;sc.classList.add('drag');});
window.addEventListener('pointermove',e=>{
  if(drag){const dx=e.clientX-drag.x;if(Math.abs(dx)>3)moved=true;sc.scrollLeft=drag.l-dx;return;}
  if(e.pointerType==='mouse'&&sc.contains(e.target))cursor(dayAt(e));
});
window.addEventListener('pointerup',()=>{drag=null;sc.classList.remove('drag');});
sc.addEventListener('mouseleave',()=>{if(!drag)cursor(sel);});
sc.addEventListener('click',e=>{if(moved){moved=false;return;}sel=dayAt(e);cursor(sel);});
sc.addEventListener('wheel',e=>{if(Math.abs(e.deltaY)>Math.abs(e.deltaX)){sc.scrollLeft+=e.deltaY;e.preventDefault();}},{passive:false});
const bM=document.getElementById('bMode');
bM.addEventListener('click',()=>{mode=mode==='ore'?'gradi':'ore';bM.textContent=mode==='ore'?'Gradi':'Ore';const c=sc.scrollLeft;draw();sc.scrollLeft=c;});
const bB=document.getElementById('bBack');
function vaiTabella(){window.location.href='tabella_home_display.php';}
bB.addEventListener('click',()=>{
  bB.disabled=true;bB.innerHTML='Caricamento&hellip;';document.body.style.cursor='wait';
  let da='';try{da=new URL(document.referrer).pathname;}catch(e){}
  if(/tabella_home_display\.php$/.test(da)&&history.length>1){
    history.back();
    setTimeout(vaiTabella,1500);   // se history.back() non fa nulla
  }else vaiTabella();
});
// se si torna al grafico dalla cronologia, ripristina il pulsante
window.addEventListener('pageshow',()=>{bB.disabled=false;bB.innerHTML='&#8592; Tabella';document.body.style.cursor='';});
document.getElementById('bOggi').addEventListener('click',()=>{sel=null;cursor(null);sc.scrollTo({left:xi(T0)-sc.clientWidth/2,behavior:'smooth'});});
let lastW=0,lastH=0;
const obs=new ResizeObserver(()=>{if(!sc.clientWidth||(sc.clientWidth===lastW&&sc.clientHeight===lastH))return;lastW=sc.clientWidth;lastH=sc.clientHeight;draw();center(sel==null?T0:sel);});
obs.observe(sc);
show(T0);
}
</script>
<?php endif; ?>
</body>
</html>
