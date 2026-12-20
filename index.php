<?php
/*
 * HYPERWAVE - single-file 3D audio visualizer
 * Drop this file on any PHP host. No Composer, no CDN, no external assets.
 * Audio capture needs HTTPS (or localhost), so plain HTTP is redirected below.
 */
declare(strict_types=1);

$APP_TITLE    = 'HYPERWAVE';
$FORCE_HTTPS  = true;   // set false only if a proxy in front already handles HTTPS
$DEFAULT_MODE = 0;      // 0 Terrain, 1 Nebula, 2 Orb, 3 Reactor, 4 Tunnel, 5 Fractal, 6 Blocks, 7 Water, 8 Snow, 9 Smoke, 10 Pie, 11 Money, 12 Trip

$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443');
$isLocal = (bool)preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', $host);

if ($FORCE_HTTPS && !$isHttps && !$isLocal && preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: microphone=(self), display-capture=(self), fullscreen=(self)');
$title = htmlspecialchars($APP_TITLE, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $title ?> - Audio Visualizer</title>
<style>
*{box-sizing:border-box}
html,body{margin:0;height:100%;background:#000;color:#cfefff;overflow:hidden;
  font-family:Consolas,Menlo,"Courier New",monospace;-webkit-tap-highlight-color:transparent}
#c{position:fixed;inset:0;width:100%;height:100%;display:block}
.ui{position:fixed;transition:opacity .5s;z-index:5}
body.idle .ui{opacity:0;pointer-events:none}
body.idle{cursor:none}
#hud{top:12px;left:14px;font-size:13px;letter-spacing:3px;text-shadow:0 0 8px #0cf}
#hud b{color:#fff}
#hud span{color:#f0c;margin-left:8px}
#bar{left:0;right:0;bottom:0;padding:10px 10px calc(10px + env(safe-area-inset-bottom));
  display:flex;flex-wrap:wrap;gap:6px;justify-content:center;
  background:linear-gradient(transparent,rgba(0,0,0,.75))}
.grp{display:flex;flex-wrap:wrap;gap:4px;justify-content:center;align-items:center}
.grp+.grp{margin-left:8px}
button,select{font:inherit;font-size:12px;color:#bfefff;background:rgba(0,20,30,.6);
  border:1px solid #0af;padding:7px 9px;letter-spacing:1px;cursor:pointer;border-radius:2px}
button:hover{background:rgba(0,120,160,.5)}
button.on{background:#0cf;color:#001018;box-shadow:0 0 10px #0cf}
button.fx.on{background:#f0c;border-color:#f0c;color:#fff;box-shadow:0 0 10px #f0c}
label{font-size:11px;letter-spacing:1px;display:flex;align-items:center;gap:6px}
input[type=range]{width:90px;accent-color:#0cf}
#start{position:fixed;inset:0;z-index:10;display:flex;align-items:center;justify-content:center;
  background:rgba(0,4,10,.55);padding:16px}
#start.hide{display:none}
#panel{max-width:440px;width:100%;border:1px solid #0cf;background:rgba(0,10,18,.85);
  padding:22px;text-align:center;box-shadow:0 0 40px rgba(0,200,255,.35)}
#panel h1{margin:0 0 4px;font-size:26px;letter-spacing:8px;color:#fff;text-shadow:0 0 14px #0cf}
#panel p{font-size:12px;line-height:1.5;color:#8fc8dc;margin:8px 0 14px}
#panel button{display:block;width:100%;margin:8px 0;padding:12px;font-size:13px}
#panel select{width:100%;margin-top:6px;display:none}
#bar select{padding:6px 4px}
#bar{max-height:60vh;overflow-y:auto}
@media (max-width:640px){#bar button,#bar select{padding:6px 6px;font-size:11px;letter-spacing:0}.grp+.grp{margin-left:0}input[type=range]{width:70px}}
#msg{color:#ff7ab8;min-height:16px;font-size:12px;margin-top:8px}
</style>
</head>
<body>
<canvas id="c"></canvas>

<div id="hud" class="ui"><b><?= $title ?></b><span id="modeName"></span></div>

<div id="bar" class="ui">
  <div class="grp" id="modes"></div>
  <div class="grp" id="fxs"></div>
  <div class="grp">
    <button id="bPal" title="Palette (P)">COLOR</button>
    <button id="bAuto" title="Auto cycle modes in order (A)">AUTO</button>
    <button id="bRnd" title="Randomize mode, colors and effects (R)">RANDOM</button>
    <label>TIMER <select id="rtime" title="Randomize automatically on a timer">
      <option value="0">OFF</option><option value="10">10s</option><option value="20">20s</option>
      <option value="30">30s</option><option value="60">1m</option><option value="120">2m</option><option value="300">5m</option>
    </select></label>
    <label>GAIN <input id="sens" type="range" min="0.3" max="4" step="0.1" value="1.2"></label>
    <button id="bAgc" class="on" title="Auto gain: evens out quiet and loud sources">AUTO GAIN</button>
    <label>QUALITY <select id="qual" title="Render resolution. AUTO adapts to keep motion smooth">
      <option value="auto">AUTO</option><option value="low">LOW</option><option value="med">MED</option><option value="high">HIGH</option>
    </select></label>
    <button id="bSrc">SOURCE</button>
    <button id="bFull" title="Fullscreen (F)">FULL</button>
  </div>
</div>

<div id="start">
  <div id="panel">
    <h1><?= $title ?></h1>
    <p>Pick an audio source. Nothing is recorded or uploaded; all analysis runs in your browser.</p>
    <button id="sMic">MICROPHONE / LINE-IN</button>
    <select id="devs" title="Input device"></select>
    <button id="sSys">SYSTEM OR TAB AUDIO</button>
    <button id="sFile">AUDIO FILE</button>
    <button id="sDemo">DEMO BEAT</button>
    <div id="msg"></div>
  </div>
</div>
<input type="file" id="file" accept="audio/*,video/*" hidden>

<script>
(function(){
'use strict';
var DEFAULT_MODE = <?= (int)$DEFAULT_MODE ?>;
var $ = function(id){ return document.getElementById(id); };
var canvas = $('c');
var gl = canvas.getContext('webgl', {antialias:false, alpha:false, powerPreference:'high-performance'})
      || canvas.getContext('experimental-webgl');
if (!gl) { $('msg').textContent = 'WebGL is not available in this browser.'; return; }
var MOBILE = Math.min(window.innerWidth, window.innerHeight) < 600;

/* ---------- tiny matrix library (column-major) ---------- */
var M4 = {
  id: function(){ return new Float32Array([1,0,0,0, 0,1,0,0, 0,0,1,0, 0,0,0,1]); },
  mul: function(a,b){ var o=new Float32Array(16),c,r,k,s;
    for(c=0;c<4;c++)for(r=0;r<4;r++){s=0;for(k=0;k<4;k++)s+=a[k*4+r]*b[c*4+k];o[c*4+r]=s;} return o; },
  persp: function(fov,asp,n,f){ var t=1/Math.tan(fov/2),o=new Float32Array(16);
    o[0]=t/asp;o[5]=t;o[10]=(f+n)/(n-f);o[11]=-1;o[14]=2*f*n/(n-f);return o; },
  look: function(e,c,u){
    var z=[e[0]-c[0],e[1]-c[1],e[2]-c[2]],l=Math.hypot(z[0],z[1],z[2]);z=[z[0]/l,z[1]/l,z[2]/l];
    var x=[u[1]*z[2]-u[2]*z[1],u[2]*z[0]-u[0]*z[2],u[0]*z[1]-u[1]*z[0]];l=Math.hypot(x[0],x[1],x[2]);x=[x[0]/l,x[1]/l,x[2]/l];
    var y=[z[1]*x[2]-z[2]*x[1],z[2]*x[0]-z[0]*x[2],z[0]*x[1]-z[1]*x[0]];
    return new Float32Array([x[0],y[0],z[0],0, x[1],y[1],z[1],0, x[2],y[2],z[2],0,
      -(x[0]*e[0]+x[1]*e[1]+x[2]*e[2]),-(y[0]*e[0]+y[1]*e[1]+y[2]*e[2]),-(z[0]*e[0]+z[1]*e[1]+z[2]*e[2]),1]); },
  rotX: function(a){var c=Math.cos(a),s=Math.sin(a);return new Float32Array([1,0,0,0, 0,c,s,0, 0,-s,c,0, 0,0,0,1]);},
  rotY: function(a){var c=Math.cos(a),s=Math.sin(a);return new Float32Array([c,0,-s,0, 0,1,0,0, s,0,c,0, 0,0,0,1]);},
  rotZ: function(a){var c=Math.cos(a),s=Math.sin(a);return new Float32Array([c,s,0,0, -s,c,0,0, 0,0,1,0, 0,0,0,1]);},
  scale: function(x,y,z){return new Float32Array([x,0,0,0, 0,y,0,0, 0,0,z,0, 0,0,0,1]);},
  trans: function(x,y,z){return new Float32Array([1,0,0,0, 0,1,0,0, 0,0,1,0, x,y,z,1]);}
};

/* ---------- WebGL helpers ---------- */
var HEAD = [
'#ifdef GL_FRAGMENT_PRECISION_HIGH','precision highp float;','#else','precision mediump float;','#endif',
'uniform float uTime,uBass,uMid,uTreb,uLevel,uBeat;',
'uniform vec2 uRes;','uniform vec3 uColA,uColB,uColC;',
'uniform sampler2D tAudio,tHist;','uniform mat4 uVP,uM;',
'#define PI 3.14159265',''].join('\n');

function sh(type, src){
  var s = gl.createShader(type); gl.shaderSource(s, HEAD + src); gl.compileShader(s);
  if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) console.error('Shader error: ' + gl.getShaderInfoLog(s) + '\n' + src);
  return s;
}
function prog(vs, fs){
  var p = gl.createProgram();
  gl.attachShader(p, sh(gl.VERTEX_SHADER, vs)); gl.attachShader(p, sh(gl.FRAGMENT_SHADER, fs));
  gl.linkProgram(p);
  if (!gl.getProgramParameter(p, gl.LINK_STATUS)) console.error('Link error: ' + gl.getProgramInfoLog(p));
  var P = {p:p, u:[], a:{}}, i, n, info;
  n = gl.getProgramParameter(p, gl.ACTIVE_UNIFORMS);
  for (i=0;i<n;i++){ info = gl.getActiveUniform(p,i); P.u.push({name:info.name, type:info.type, loc:gl.getUniformLocation(p,info.name)}); }
  n = gl.getProgramParameter(p, gl.ACTIVE_ATTRIBUTES);
  for (i=0;i<n;i++){ info = gl.getActiveAttrib(p,i); P.a[info.name] = gl.getAttribLocation(p,info.name); }
  return P;
}
function mesh(attrs, idx){
  var m = {attrs:{}, count:0, idx:null}, k, b;
  for (k in attrs){
    b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b);
    gl.bufferData(gl.ARRAY_BUFFER, attrs[k][0], gl.STATIC_DRAW);
    m.attrs[k] = {buf:b, size:attrs[k][1]}; m.count = attrs[k][0].length / attrs[k][1];
  }
  if (idx){ m.idx = gl.createBuffer(); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, m.idx);
    gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, idx, gl.STATIC_DRAW); m.count = idx.length; }
  return m;
}
var G = { uTime:0, uBass:0, uMid:0, uTreb:0, uLevel:0, uBeat:0, uRes:[1,1],
  uColA:[0,.9,1], uColB:[1,0,.8], uColC:[1,.9,.2], tAudio:0, tHist:1, uVP:M4.id(), uM:M4.id(), uT2:0 };
var MAXA = 8;
function draw(P, m, mode, X){
  var i, u, v, k, loc, a;
  gl.useProgram(P.p);
  for (i=0;i<P.u.length;i++){
    u = P.u[i]; v = (X && X[u.name] !== undefined) ? X[u.name] : G[u.name];
    if (v === undefined) continue;
    switch(u.type){
      case gl.FLOAT: gl.uniform1f(u.loc, v); break;
      case gl.FLOAT_VEC2: gl.uniform2fv(u.loc, v); break;
      case gl.FLOAT_VEC3: gl.uniform3fv(u.loc, v); break;
      case gl.FLOAT_MAT4: gl.uniformMatrix4fv(u.loc, false, v); break;
      case gl.SAMPLER_2D: gl.uniform1i(u.loc, v); break;
    }
  }
  for (i=0;i<MAXA;i++) gl.disableVertexAttribArray(i);
  for (k in m.attrs){
    loc = P.a[k]; if (loc === undefined || loc < 0) continue;
    a = m.attrs[k]; gl.bindBuffer(gl.ARRAY_BUFFER, a.buf);
    gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, a.size, gl.FLOAT, false, 0, 0);
  }
  if (m.idx){ gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, m.idx); gl.drawElements(mode, m.count, gl.UNSIGNED_SHORT, 0); }
  else gl.drawArrays(mode, 0, m.count);
}
function dataTex(unit, w, h, data){
  var t = gl.createTexture(); gl.activeTexture(gl.TEXTURE0 + unit); gl.bindTexture(gl.TEXTURE_2D, t);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, data);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
  return t;
}
function makeRT(){
  var t = gl.createTexture(); gl.activeTexture(gl.TEXTURE0 + 4); gl.bindTexture(gl.TEXTURE_2D, t);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
  return {tex:t, fb:gl.createFramebuffer()};
}
function sizeRT(rt, w, h){
  gl.activeTexture(gl.TEXTURE0 + 4); gl.bindTexture(gl.TEXTURE_2D, rt.tex);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
  gl.bindFramebuffer(gl.FRAMEBUFFER, rt.fb);
  gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, rt.tex, 0);
  gl.clearColor(0,0,0,1); gl.clear(gl.COLOR_BUFFER_BIT);
}
function bindTex(unit, tex){ gl.activeTexture(gl.TEXTURE0 + unit); gl.bindTexture(gl.TEXTURE_2D, tex); }

/* ---------- shaders ---------- */
var VS_FULL = 'attribute vec2 aPos; varying vec2 vUv; void main(){ vUv=aPos*.5+.5; gl_Position=vec4(aPos,0.,1.); }';

var pComp = prog(VS_FULL, [
'varying vec2 vUv; uniform sampler2D tScene,tPrev; uniform float uDecay,uZoom,uRot;',
'void main(){ vec3 cur=texture2D(tScene,vUv).rgb; vec2 p=vUv-.5; float c=cos(uRot),s=sin(uRot);',
' p=mat2(c,-s,s,c)*p*uZoom; vec3 prev=texture2D(tPrev,p+.5).rgb*uDecay;',
' gl_FragColor=vec4(max(cur,prev),1.); }'].join('\n'));

var pFinal = prog(VS_FULL, [
'varying vec2 vUv; uniform sampler2D tMain; uniform float uKal,uRgb,uScan,uGlitch,uSharp,uInvert;',
'float hash(float n){ return fract(sin(n)*43758.5453); }',
'void main(){ vec2 uv=vUv; float asp=uRes.x/uRes.y;',
' if(uKal>.5){ vec2 p=uv-.5; p.x*=asp; float a=atan(p.y,p.x)+uTime*.05, r=length(p); float seg=PI/4.;',
'  a=mod(a,2.*seg); a=abs(a-seg); p=r*vec2(cos(a),sin(a)); p.x/=asp; uv=p+.5; }',
' if(uGlitch>.5){ float band=floor(uv.y*26.+uTime*5.); float g=step(.8,hash(band+floor(uTime*13.)))*smoothstep(.45,1.,uBeat);',
'  uv.x+=(hash(band*1.7)-.5)*.14*g; }',
' vec2 d=(uv-.5)*(.003+.035*uBeat)*uRgb;',
' vec3 col=vec3(texture2D(tMain,uv+d).r,texture2D(tMain,uv).g,texture2D(tMain,uv-d).b);',
' vec2 px=1./uRes;',
' if(uSharp>.5){ vec3 b=texture2D(tMain,uv+vec2(px.x,0.)).rgb+texture2D(tMain,uv-vec2(px.x,0.)).rgb',
'  +texture2D(tMain,uv+vec2(0.,px.y)).rgb+texture2D(tMain,uv-vec2(0.,px.y)).rgb;',
'  col=max(col+(col-b*.25)*1.8,0.); }',
' vec3 glow=vec3(0.); float rad=uRes.y/160.;',
' for(int i=0;i<8;i++){ float a=float(i)*.785398; vec2 o=vec2(cos(a),sin(a))*px*rad;',
'  glow+=texture2D(tMain,uv+o).rgb+texture2D(tMain,uv+o*2.6).rgb; }',
' col+=glow/16.*(.75+uBass*.6)*mix(1.,.35,uSharp);',
' col*=1.-uScan*.22*step(mod(gl_FragCoord.y,3.),1.);',
' col*=1.-smoothstep(.4,1.05,length(vUv-.5))*.9;',
' col=1.-exp(-col*1.5);',
' col=mix(col,1.-col,uInvert);',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var pSun = prog(VS_FULL, [
'varying vec2 vUv; uniform float uHor;',
'void main(){ vec2 p=vUv-vec2(.5,uHor+.09); p.x*=uRes.x/uRes.y; float r=length(p); float R=.2+uBass*.03;',
' float disc=1.-smoothstep(R-.006,R,r);',
' float str=step(0.,sin(p.y*120.-uTime*2.)+p.y/R*1.6+.35);',
' float above=step(uHor,vUv.y);',
' vec3 c=mix(uColB,uColC,clamp(p.y/R*.5+.5,0.,1.))*disc*str*above*(.55+uBeat*.35);',
' c+=uColB*exp(-r*4.5)*.22*above;',
' c+=uColA*exp(-abs(vUv.y-uHor)*60.)*(.35+uBass*.5);',
' gl_FragColor=vec4(c,1.); }'].join('\n'));

var pTerr = prog([
'attribute vec2 aUv; uniform float uPhase; varying float vH; varying float vF;',
'void main(){ float fx=abs(aUv.x*2.-1.); float v=(1.-aUv.y)*(62./64.)+(1.5-uPhase)/64.;',
' float h=texture2D(tHist,vec2((1.-fx)*.9,v)).r; float e=pow(fx,1.5);',
' float y=h*(1.+11.*e)+e*2.; vH=h;',
' vF=smoothstep(0.,.1,aUv.y)*(1.-smoothstep(.8,1.,aUv.y)*.8);',
' gl_Position=uVP*vec4((aUv.x-.5)*90.,y,12.-aUv.y*95.,1.); }'].join('\n'), [
'varying float vH; varying float vF;',
'void main(){ vec3 c=mix(uColA,uColB,clamp(vH*1.7,0.,1.)); c=mix(c,uColC,smoothstep(.55,1.,vH));',
' gl_FragColor=vec4(c*vF*(.3+vH*1.4+uBeat*.2),1.); }'].join('\n'));

var pStar = prog([
'attribute vec3 aPos; attribute float aRnd; varying float vA;',
'void main(){ gl_Position=uVP*uM*vec4(aPos,1.); vA=(.5+.5*sin(uTime*(1.+aRnd*3.)+aRnd*40.))*(.35+uTreb*1.6);',
' gl_PointSize=(1.+aRnd*2.)*uRes.y/700.; }'].join('\n'),
'varying float vA; void main(){ gl_FragColor=vec4(mix(vec3(1.),uColA,.4)*vA,1.); }');

var pNeb = prog([
'attribute vec3 aPos; attribute float aRnd; varying float vS; varying float vR;',
'void main(){ float s=texture2D(tAudio,vec2(abs(aPos.y)*.85,.5)).r;',
' float sw=sin(aPos.x*3.+uTime*.7+aRnd*6.283)*cos(aPos.z*3.-uTime*.5);',
' float r=3.+s*3.6*(.4+aRnd)+sw*.35+uBeat*.6*aRnd;',
' float dust=step(.78,fract(aRnd*7.13)); r*=mix(1.,.2+fract(aRnd*3.7)*2.2,dust);',
' float tw=uTime*.4*dust*(aRnd-.5); float c=cos(tw),sn=sin(tw);',
' vec3 d=vec3(aPos.x*c-aPos.z*sn,aPos.y,aPos.x*sn+aPos.z*c);',
' gl_Position=uVP*uM*vec4(d*r,1.); vS=s; vR=aRnd;',
' gl_PointSize=max(1.,(1.5+s*5.+uBeat*2.)*uRes.y/650.*(9./gl_Position.w)); }'].join('\n'), [
'varying float vS; varying float vR;',
'void main(){ float a=1.-smoothstep(.1,.5,length(gl_PointCoord-.5));',
' vec3 c=mix(uColA,uColB,vS); c=mix(c,uColC,step(.93,vR));',
' gl_FragColor=vec4(c*a*(.16+vS*.9),1.); }'].join('\n'));

var pOrb = prog([
'attribute vec3 aPos; uniform float uScale; varying float vD;',
'void main(){ vec3 n=aPos; float s=texture2D(tAudio,vec2(abs(n.y)*.7,.5)).r;',
' float a=sin(n.x*4.+uTime*1.3)*sin(n.y*5.-uTime*1.1)*sin(n.z*4.5+uTime*.9);',
' float b=sin(n.x*11.+uTime*2.)*sin(n.y*13.+uTime*1.7)*sin(n.z*12.-uTime*2.3);',
' float d=a*(.25+uBass*1.3)+b*(.05+uTreb*.7)+s*.9+uBeat*.3; vD=d;',
' gl_Position=uVP*uM*vec4(n*(2.2+d)*uScale,1.); gl_PointSize=max(1.5,2.5*uRes.y/700.); }'].join('\n'), [
'varying float vD; uniform float uBright;',
'void main(){ vec3 c=mix(uColA,uColB,clamp(vD*.8+.3,0.,1.)); c=mix(c,uColC,smoothstep(.9,1.8,vD));',
' gl_FragColor=vec4(c*(.3+abs(vD)*.6)*uBright,1.); }'].join('\n'));

var pBasic = prog([
'attribute vec3 aPos; uniform float uFall; varying float vF;',
'void main(){ vec4 w=uM*vec4(aPos,1.); vF=1./(1.+dot(w.xz,w.xz)*uFall); gl_Position=uVP*w; }'].join('\n'),
'varying float vF; uniform vec3 uColor; void main(){ gl_FragColor=vec4(uColor*vF,1.); }');

var pBars = prog([
'attribute vec3 aBox; attribute float aBar; uniform float uR,uH,uOff; varying float vY; varying float vS;',
'void main(){ float t=fract(aBar+uOff); float s=texture2D(tAudio,vec2(abs(t*2.-1.)*.9,.5)).r;',
' float ang=aBar*2.*PI; float c=cos(ang),sn=sin(ang); float h=(.06+s*s*6.5)*uH;',
' vec3 p=vec3(c*uR,0.,sn*uR)+vec3(c*aBox.x-sn*aBox.z,aBox.y*h,sn*aBox.x+c*aBox.z);',
' vY=aBox.y; vS=s; gl_Position=uVP*uM*vec4(p,1.); }'].join('\n'), [
'varying float vY; varying float vS; uniform float uBright;',
'void main(){ vec3 c=mix(uColA,uColB,vS); c=mix(c,uColC,smoothstep(.65,1.,vS)*vY);',
' gl_FragColor=vec4(c*(.1+.45*vY*vY+vS*.3)*uBright,1.); }'].join('\n'));

var pWave = prog([
'attribute float aT; uniform float uR;',
'void main(){ float w=texture2D(tAudio,vec2(abs(aT*2.-1.),.5)).g-.5; float a=aT*2.*PI; float r=uR+w*1.6;',
' gl_Position=uVP*uM*vec4(cos(a)*r,w*3.,sin(a)*r,1.); }'].join('\n'),
'uniform vec3 uColor; void main(){ gl_FragColor=vec4(uColor,1.); }');

var pTun = prog(VS_FULL, [
'varying vec2 vUv;',
'float hash(vec2 p){ return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453); }',
'void main(){ vec2 p=(vUv-.5)*2.; p.x*=uRes.x/uRes.y; p+=.18*vec2(sin(uTime*.7),cos(uTime*.5));',
' float r=length(p)+1e-4; float a=atan(p.y,p.x); float z=.7/r+uTime*1.6;',
' a+=sin(z*.25+uTime*.3)*.6; float am=abs(mod(a+PI,2.*PI)-PI); float f=am/PI;',
' float s=texture2D(tAudio,vec2(f*.85,.5)).r;',
' float ga=abs(fract(a/PI*12.)-.5), gz=abs(fract(z*2.)-.5);',
' float line=smoothstep(.44,.5,ga)+smoothstep(.42,.5,gz);',
' vec2 cell=vec2(floor(a/PI*12.),floor(z*2.));',
' float lit=step(1.25-s*1.1,hash(cell));',
' vec3 col=mix(uColA,uColB,f)*line*(.25+s*1.6)+mix(uColB,uColC,s)*lit*(.15+s*.5);',
' col*=smoothstep(.02,.7,r);',
' float w=texture2D(tAudio,vec2(f,.5)).g-.5; float rr=.3+uBass*.15+w*.3;',
' col+=uColC*(1.-smoothstep(0.,.025,abs(r-rr)))*1.4;',
' col+=uColA*exp(-r*7.)*(.4+uBeat*1.6);',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var pFrac = prog(VS_FULL, [
'varying vec2 vUv;',
'void main(){ vec2 p=(vUv-.5)*2.; p.x*=uRes.x/uRes.y; float t=uTime*.12; float c=cos(t),s=sin(t);',
' p=mat2(c,-s,s,c)*p*(1.35-uBass*.35);',
' vec2 k=vec2(.78+.14*sin(uTime*.21)+uMid*.12,.62+.14*cos(uTime*.17)+uBass*.1);',
' vec3 col=vec3(0.);',
' for(int i=0;i<8;i++){ p=abs(p)/clamp(dot(p,p),.06,8.)-k; float d=length(p); float fi=float(i)/8.;',
'  vec3 pc=mix(mix(uColA,uColB,fi),uColC,.5+.5*sin(d*3.+uTime+fi*6.));',
'  col+=pc*exp(-16.*abs(d-.45-.35*uBass-.2*uTreb*fi)); }',
' col*=.2*(.35+uLevel*1.6+uBeat*.5);',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var pBlock = prog([
'attribute vec3 aBox; attribute vec2 aCell; attribute float aShade; varying float vH; varying float vSh; varying float vTop;',
'void main(){ float d=length(aCell-.5)*2.; float h=texture2D(tHist,vec2(.02+d*.55,min(d*.5,.98))).r;',
' h=floor(h*12.+.5)/12.; vH=h; vSh=aShade; vTop=aBox.y;',
' vec3 p=vec3((aCell.x-.5)*26.+aBox.x,aBox.y*(.12+h*7.5),(aCell.y-.5)*26.+aBox.z);',
' gl_Position=uVP*uM*vec4(p,1.); }'].join('\n'), [
'varying float vH; varying float vSh; varying float vTop;',
'void main(){ vec3 c=mix(uColA,uColB,clamp(vH*1.4,0.,1.)); c=mix(c,uColC,smoothstep(.6,1.,vH)*vTop);',
' gl_FragColor=vec4(c*vSh*(.05+vH*.42)*(.35+.65*vTop),1.); }'].join('\n'));

var pWater = prog(VS_FULL, [
'varying vec2 vUv;',
'float hgt(vec2 q){ float r=length(q-vec2(0.,-14.)); float v=min(r*.035,.98);',
' float a=texture2D(tHist,vec2(.04,v)).r; float m=texture2D(tHist,vec2(.45,v)).r;',
' return a*1.1*sin(r*1.4-uTime*5.)*exp(-r*.03)+m*.3*sin(r*5.-uTime*8.)+.07*sin(q.x*1.3+uTime)*sin(q.y*1.7-uTime*1.3); }',
'vec3 sky(vec3 d){ float h=max(d.y,0.); vec3 c=mix(uColB*.4,vec3(0.,.01,.05),pow(h,.45));',
' float m=dot(d,normalize(vec3(0.,.3,-1.)));',
' c+=uColC*smoothstep(.9955,.997,m)*(1.+uBeat*.6); c+=uColC*pow(max(m,0.),50.)*.4; return c; }',
'void main(){ vec2 p=(vUv-.5)*2.; p.x*=uRes.x/uRes.y;',
' vec3 ro=vec3(0.,3.+uBass*.5,4.); vec3 d=normalize(vec3(p.x,p.y+.05,-1.6)); vec3 col;',
' if(d.y<-.002){ float t=-ro.y/d.y; vec2 q=ro.xz+d.xz*t; float e=.08+t*.012; float h0=hgt(q);',
'  vec3 n=normalize(vec3(hgt(q-vec2(e,0.))-hgt(q+vec2(e,0.)),2.*e,hgt(q-vec2(0.,e))-hgt(q+vec2(0.,e))));',
'  vec3 r=reflect(d,n); r.y=abs(r.y); float fr=.12+.88*pow(1.-max(dot(-d,n),0.),3.);',
'  col=sky(r)*fr+uColA*.05; col+=mix(uColA,uColB,clamp(h0+.5,0.,1.))*max(h0,0.)*.9;',
'  float fog=exp(-t*.014); col=col*fog+uColB*.25*(1.-fog); }',
' else col=sky(d);',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var pAurora = prog(VS_FULL, [
'varying vec2 vUv;',
'void main(){ vec2 p=vUv; vec3 col=vec3(0.,.008,.03)*(1.-p.y);',
' for(int i=0;i<2;i++){ float fi=float(i); float x=p.x+.03*sin(p.y*8.+uTime*.6+fi*2.)+fi*.07;',
'  float s=texture2D(tAudio,vec2(abs(fract(x)*2.-1.)*.8,.5)).r;',
'  float base=.4+fi*.08+.06*sin(x*6.+uTime*.4+fi); float top=base+.06+s*.5;',
'  float cur=smoothstep(base-.02,base,p.y)*(1.-smoothstep(base,top,p.y));',
'  float rays=.55+.45*sin(x*150.+sin(uTime+x*9.)*3.);',
'  col+=mix(uColA,uColB,clamp((p.y-base)/(top-base),0.,1.))*cur*rays*(.25+s*.9)*(1.-fi*.4); }',
' float hill=.2+.05*sin(p.x*5.+1.)+.03*sin(p.x*13.);',
' col=mix(col,mix(vec3(.5,.6,.7),uColA,.3)*(.1+uLevel*.5+uBeat*.1),1.-smoothstep(hill-.01,hill,p.y));',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var pSnow = prog([
'attribute vec3 aPos; attribute float aRnd; uniform float uT2; varying float vA;',
'void main(){ vec3 p=aPos; p.y=mod(p.y-uT2*(1.5+aRnd*2.5),30.)-10.;',
' p.x+=sin(uTime*.8+aRnd*30.+p.y*.3)*(.5+uMid*3.);',
' p.x=mod(p.x+uT2*(.4+aRnd*.5)+20.,40.)-20.;',
' gl_Position=uVP*vec4(p,1.); vA=.3+uTreb*1.6+aRnd*.3+uBeat*.3;',
' gl_PointSize=max(1.,(2.+aRnd*4.+uBeat*3.)*uRes.y/700.*(10./gl_Position.w)); }'].join('\n'), [
'varying float vA;',
'void main(){ float a=1.-smoothstep(.05,.5,length(gl_PointCoord-.5));',
' gl_FragColor=vec4(mix(vec3(1.),uColA,.3)*a*vA,1.); }'].join('\n'));

var pSmoke = prog(VS_FULL, [
'varying vec2 vUv; uniform float uT2;',
'float hash(vec2 p){ return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453); }',
'float noise(vec2 p){ vec2 i=floor(p),f=fract(p); f=f*f*(3.-2.*f);',
' return mix(mix(hash(i),hash(i+vec2(1.,0.)),f.x),mix(hash(i+vec2(0.,1.)),hash(i+vec2(1.,1.)),f.x),f.y); }',
'float fbm(vec2 p){ float v=0.,a=.5; for(int i=0;i<5;i++){ v+=a*noise(p); p=p*2.03+vec2(1.7,9.2); a*=.5; } return v; }',
'void main(){ vec2 p=(vUv-.5)*2.; p.x*=uRes.x/uRes.y;',
' float s=texture2D(tAudio,vec2(abs(vUv.x*2.-1.)*.8,.5)).r;',
' vec2 q=p*1.5; q.y-=uT2*.3;',
' vec2 w=vec2(fbm(q+vec2(0.,uTime*.1)),fbm(q+vec2(5.2,1.3)-uTime*.08));',
' float f=fbm(q+w*(1.6+uBass*2.2)+vec2(uTime*.05,0.));',
' float plume=1.-smoothstep(-1.,1.1,p.y-s*1.6);',
' float dens=pow(f,1.6)*(.2+plume*1.3)*(.3+uLevel*1.2);',
' vec3 col=mix(uColA*.7,uColB,clamp(w.x*1.4-.2,0.,1.))*dens*1.1;',
' col+=uColC*pow(dens,3.)*(.6+uBeat*1.2);',
' col+=uColC*(1.-smoothstep(0.,.5+s,p.y+1.05))*s*.5;',
' gl_FragColor=vec4(col,1.); }'].join('\n'));

var FS_SOLID = [
'varying float vH; varying float vSh; varying float vTop;',
'void main(){ vec3 c=mix(uColA,uColB,clamp(vH*1.4,0.,1.)); c=mix(c,uColC,smoothstep(.6,1.,vH)*vTop);',
' gl_FragColor=vec4(c*vSh*(.06+vH*.5)*(.35+.65*vTop),1.); }'].join('\n');
var pPie = prog([
'attribute vec3 aW; attribute float aBand; attribute float aShade; varying float vSh; varying float vS; varying float vB;',
'void main(){ float s=texture2D(tAudio,vec2(aBand*.85,.5)).r; float r=mix(3.3,5.2+s*6.5,aW.y);',
' vSh=aShade; vS=s; vB=aBand;',
' gl_Position=uVP*uM*vec4(cos(aW.x)*r,aW.z*(.3+s*2.2),sin(aW.x)*r,1.); }'].join('\n'), [
'varying float vSh; varying float vS; varying float vB;',
'void main(){ vec3 c=vB<.5?mix(uColA,uColB,vB*2.):mix(uColB,uColC,vB*2.-1.);',
' gl_FragColor=vec4(c*vSh*(.1+vS*.6),1.); }'].join('\n'));
var pCol = prog([
'attribute vec3 aBox; attribute vec3 aCol; attribute float aShade; varying float vH; varying float vSh; varying float vTop;',
'void main(){ float ring=length(aCol.xy)/2.7; float s=texture2D(tAudio,vec2(aCol.z*.85,.5)).r;',
' float h=(.6+s*13.)*(1.-ring*.7); vH=s; vSh=aShade; vTop=aBox.y;',
' gl_Position=uVP*uM*vec4(aCol.x+aBox.x,aBox.y*h,aCol.y+aBox.z,1.); }'].join('\n'), FS_SOLID);

var pStack = prog([
'attribute vec3 aBox; attribute float aBar; attribute float aShade; uniform float uR,uOff,uMax; varying float vY; varying float vSh; varying float vS; varying float vTop;',
'void main(){ float t=fract(aBar+uOff); float s=texture2D(tAudio,vec2(abs(t*2.-1.)*.9,.5)).r;',
' float coins=floor(s*uMax+1.); float ang=aBar*2.*PI;',
' vec3 p=vec3(cos(ang)*uR+aBox.x,aBox.y*coins*.24,sin(ang)*uR+aBox.z);',
' vY=aBox.y*coins; vSh=aShade; vS=s; vTop=aBox.y; gl_Position=uVP*uM*vec4(p,1.); }'].join('\n'), [
'varying float vY; varying float vSh; varying float vS; varying float vTop;',
'void main(){ vec3 gold=mix(vec3(1.,.72,.15),uColC,.25); float edge=.5+.5*step(.18,fract(vY));',
' float top=step(.999,vTop);',
' gl_FragColor=vec4(gold*vSh*mix(edge,1.3,top)*(.22+vS*.5+uBeat*.1),1.); }'].join('\n'));
var pCoin = prog([
'attribute vec3 aPos; attribute float aRnd; uniform float uT2; varying float vR; varying float vSpin;',
'void main(){ vec3 p=aPos; p.y=mod(p.y-uT2*(2.+aRnd*3.),30.)-6.; p.x+=sin(uTime+aRnd*30.)*.5;',
' gl_Position=uVP*vec4(p,1.); vR=aRnd; vSpin=uTime*(2.+aRnd*4.)+aRnd*50.;',
' gl_PointSize=max(4.,(30.+aRnd*22.+uBeat*10.)*uRes.y/700.*(10./gl_Position.w)); }'].join('\n'), [
'uniform sampler2D tCoin; varying float vR; varying float vSpin;',
'void main(){ vec2 c=gl_PointCoord; float w=cos(vSpin); float x=(c.x-.5)/max(abs(w),.08)+.5;',
' if(x<0.||x>1.) discard; float cell=floor(vR*3.999);',
' vec2 uv=(vec2(mod(cell,2.),floor(cell/2.))+vec2(x,c.y))*.5; vec4 t=texture2D(tCoin,uv);',
' gl_FragColor=vec4(t.rgb*t.a*(.45+.4*abs(w)+uTreb*.8),1.); }'].join('\n'));

var pBill = prog([
'attribute vec3 aPos; attribute float aRnd; uniform float uT2; varying float vR; varying float vSpin;',
'void main(){ vec3 p=aPos; p.y=mod(p.y-uT2*(1.2+aRnd*1.6),30.)-6.; p.x+=sin(uTime*1.4+aRnd*30.)*1.6; p.z+=cos(uTime*1.1+aRnd*17.)*1.2;',
' gl_Position=uVP*vec4(p,1.); vR=aRnd; vSpin=uTime*(1.5+aRnd*2.5)+aRnd*50.;',
' gl_PointSize=max(6.,(70.+aRnd*40.+uBeat*14.)*uRes.y/700.*(10./gl_Position.w)); }'].join('\n'), [
'uniform sampler2D tBill; varying float vR; varying float vSpin;',
'void main(){ vec2 c=gl_PointCoord-.5; float a=sin(vSpin*.35)*.9+vR*6.283; float cs=cos(a),sn=sin(a);',
' c=vec2(c.x*cs-c.y*sn,c.x*sn+c.y*cs); float fl=cos(vSpin);',
' vec2 uv=vec2(c.x/.9+.5,c.y/(.4*max(abs(fl),.1))+.5);',
' if(uv.x<0.||uv.x>1.||uv.y<0.||uv.y>1.) discard;',
' vec3 t=texture2D(tBill,uv).rgb; gl_FragColor=vec4(t*(.35+.45*abs(fl)+uTreb*.6),1.); }'].join('\n'));

var pTrip = prog([
'attribute vec2 aUv; uniform float uPhase,uVar,uSide,uTwist,uRoll,uGap; varying float vH; varying float vF; varying vec2 vP;',
'void main(){ float v=(1.-aUv.y)*(62./64.)+(1.5-uPhase)/64.;',
' float h=texture2D(tHist,vec2((1.-abs(aUv.x*2.-1.))*.9,v)).r;',
' float x=(aUv.x-.5)*70.; float z=10.-aUv.y*95.; float y=h*7.;',
' if(uVar>.5&&uVar<1.5) y=floor(h*6.+.5)*1.3;',
' if(uVar>1.5) y=(sin(x*.35+uTime*2.)*sin(z*.25-uTime*3.)*.5+.5)*(1.+uBass*5.)+h*3.;',
' vec2 q=vec2(x,uSide*(y-uGap)); float a=uRoll+aUv.y*uTwist; float c=cos(a),s=sin(a);',
' q=vec2(q.x*c-q.y*s,q.x*s+q.y*c);',
' vH=h; vF=smoothstep(0.,.08,aUv.y)*(1.-smoothstep(.75,1.,aUv.y)); vP=aUv;',
' gl_Position=uVP*vec4(q,z,1.); }'].join('\n'), [
'varying float vH; varying float vF; varying vec2 vP; uniform float uHue;',
'void main(){ float hue=vP.y*1.6+vH*.9+uTime*.3+uHue+vP.x*.4;',
' vec3 rb=.5+.5*cos(6.2832*(hue+vec3(0.,.33,.67)));',
' vec3 pc=mix(uColA,uColB,clamp(vH*1.6,0.,1.));',
' gl_FragColor=vec4(mix(rb,pc,.3)*vF*(.3+vH*1.4+uBeat*.25),1.); }'].join('\n'));

/* ---------- geometry ---------- */
var quad = mesh({aPos:[new Float32Array([-1,-1, 1,-1, -1,1, 1,1]), 2]});

function gridLines(cols, rows, wrapX){
  var idx = [], x, y, i;
  for (y=0;y<rows;y++) for (x=0;x<cols;x++){
    i = y*cols + x;
    if (x < cols-1) idx.push(i, i+1); else if (wrapX) idx.push(i, y*cols);
    if (y < rows-1) idx.push(i, i+cols);
  }
  return new Uint16Array(idx);
}
var terrain = (function(){
  var C=96, R=64, uv=new Float32Array(C*R*2), x, y, n=0;
  for (y=0;y<R;y++) for (x=0;x<C;x++){ uv[n++]=x/(C-1); uv[n++]=y/(R-1); }
  return mesh({aUv:[uv,2]}, gridLines(C,R,false));
})();
function rndDir(){ var z=Math.random()*2-1, a=Math.random()*6.2832, r=Math.sqrt(1-z*z); return [r*Math.cos(a), z, r*Math.sin(a)]; }
var stars = (function(){
  var N=1400, p=new Float32Array(N*3), r=new Float32Array(N), i, d;
  for (i=0;i<N;i++){ d=rndDir(); p[i*3]=d[0]*160; p[i*3+1]=d[1]*160; p[i*3+2]=d[2]*160; r[i]=Math.random(); }
  return mesh({aPos:[p,3], aRnd:[r,1]});
})();
var nebula = (function(){
  var N=MOBILE?14000:36000, p=new Float32Array(N*3), r=new Float32Array(N), i, y, a, q, g=Math.PI*(3-Math.sqrt(5));
  for (i=0;i<N;i++){ y=1-2*(i+.5)/N; q=Math.sqrt(1-y*y); a=i*g; p[i*3]=q*Math.cos(a); p[i*3+1]=y; p[i*3+2]=q*Math.sin(a); r[i]=Math.random(); }
  return mesh({aPos:[p,3], aRnd:[r,1]});
})();
var sphere = (function(){
  var C=64, R=41, p=new Float32Array(C*R*3), x, y, n=0, th, ph;
  for (y=0;y<R;y++) for (x=0;x<C;x++){ th=Math.PI*(y+.5)/R; ph=2*Math.PI*x/C;
    p[n++]=Math.sin(th)*Math.cos(ph); p[n++]=Math.cos(th); p[n++]=Math.sin(th)*Math.sin(ph); }
  return {lines:mesh({aPos:[p,3]}, gridLines(C,R,true)), points:mesh({aPos:[p,3]})};
})();
var circle = (function(){
  var N=160, p=new Float32Array(N*3), i, a;
  for (i=0;i<N;i++){ a=i/N*6.2832; p[i*3]=Math.cos(a); p[i*3+1]=0; p[i*3+2]=Math.sin(a); }
  return mesh({aPos:[p,3]});
})();
var floor = (function(){
  var p=[], i, S=30;
  for (i=-S;i<=S;i+=2){ p.push(i,0,-S, i,0,S, -S,0,i, S,0,i); }
  return mesh({aPos:[new Float32Array(p),3]});
})();
var bars = (function(){
  var N=128, box=[], bar=[], b, f, v, hw=.05, hd=.085;
  var c=[[-hw,0,-hd],[hw,0,-hd],[hw,0,hd],[-hw,0,hd],[-hw,1,-hd],[hw,1,-hd],[hw,1,hd],[-hw,1,hd]];
  var faces=[[0,1,5,0,5,4],[1,2,6,1,6,5],[2,3,7,2,7,6],[3,0,4,3,4,7],[4,5,6,4,6,7]];
  for (b=0;b<N;b++) for (f=0;f<faces.length;f++) for (v=0;v<6;v++){
    box.push(c[faces[f][v]][0], c[faces[f][v]][1], c[faces[f][v]][2]); bar.push(b/N); }
  return mesh({aBox:[new Float32Array(box),3], aBar:[new Float32Array(bar),1]});
})();
var waveRing = (function(){
  var N=256, t=new Float32Array(N), i; for (i=0;i<N;i++) t[i]=i/N;
  return mesh({aT:[t,1]});
})();

var blocks = (function(){
  var N=26, box=[], cell=[], shade=[], x, z, f, v, k, hs=.36;
  var c=[[-hs,0,-hs],[hs,0,-hs],[hs,0,hs],[-hs,0,hs],[-hs,1,-hs],[hs,1,-hs],[hs,1,hs],[-hs,1,hs]];
  var faces=[[0,1,5,0,5,4],[1,2,6,1,6,5],[2,3,7,2,7,6],[3,0,4,3,4,7],[4,5,6,4,6,7]], sh=[.45,.7,.45,.7,1];
  for (z=0;z<N;z++) for (x=0;x<N;x++) for (f=0;f<5;f++) for (v=0;v<6;v++){
    k = c[faces[f][v]]; box.push(k[0],k[1],k[2]); cell.push((x+.5)/N,(z+.5)/N); shade.push(sh[f]); }
  return mesh({aBox:[new Float32Array(box),3], aCell:[new Float32Array(cell),2], aShade:[new Float32Array(shade),1]});
})();
var snow = (function(){
  var N=MOBILE?6000:14000, p=new Float32Array(N*3), r=new Float32Array(N), i;
  for (i=0;i<N;i++){ p[i*3]=Math.random()*40; p[i*3+1]=Math.random()*30; p[i*3+2]=-32+Math.random()*40; r[i]=Math.random(); }
  return mesh({aPos:[p,3], aRnd:[r,1]});
})();

var pie = (function(){
  var N=16, SEG=8, w=[], band=[], sh=[], i, j, a0, a1, gap=.035, step=Math.PI*2/N;
  function v(a, rf, yf, b, s){ w.push(a, rf, yf); band.push(b); sh.push(s); }
  function quad4(p, b, s){ [0,1,2,0,2,3].forEach(function(k){ v(p[k][0], p[k][1], p[k][2], b, s); }); }
  for (i=0;i<N;i++){
    var b=(i+.5)/N, A=i*step+gap, B=(i+1)*step-gap;
    for (j=0;j<SEG;j++){
      a0=A+(B-A)*j/SEG; a1=A+(B-A)*(j+1)/SEG;
      quad4([[a0,0,1],[a1,0,1],[a1,1,1],[a0,1,1]], b, 1);
      quad4([[a0,1,0],[a1,1,0],[a1,1,1],[a0,1,1]], b, .55);
    }
    quad4([[A,0,0],[A,1,0],[A,1,1],[A,0,1]], b, .4);
    quad4([[B,0,0],[B,1,0],[B,1,1],[B,0,1]], b, .4);
  }
  return mesh({aW:[new Float32Array(w),3], aBand:[new Float32Array(band),1], aShade:[new Float32Array(sh),1]});
})();
var columns = (function(){
  var box=[], col=[], shade=[], f, v, k, r, n, i, a, hs=.24;
  var c=[[-hs,0,-hs],[hs,0,-hs],[hs,0,hs],[-hs,0,hs],[-hs,1,-hs],[hs,1,-hs],[hs,1,hs],[-hs,1,hs]];
  var faces=[[0,1,5,0,5,4],[1,2,6,1,6,5],[2,3,7,2,7,6],[3,0,4,3,4,7],[4,5,6,4,6,7]], sh=[.45,.7,.45,.7,1];
  for (r=0;r<5;r++){
    n = r === 0 ? 1 : r*6;
    for (i=0;i<n;i++){
      a = i/n*Math.PI*2 + r*.4;
      var cx=Math.cos(a)*r*.62, cz=Math.sin(a)*r*.62, b=.02 + r*.14 + Math.abs(i/n*2-1)*.4;
      for (f=0;f<5;f++) for (v=0;v<6;v++){ k=c[faces[f][v]]; box.push(k[0],k[1],k[2]); col.push(cx,cz,b); shade.push(sh[f]); }
    }
  }
  return mesh({aBox:[new Float32Array(box),3], aCol:[new Float32Array(col),3], aShade:[new Float32Array(shade),1]});
})();

var stacks = (function(){
  var N=28, S=10, box=[], bar=[], sh=[], b, i, a0, a1, r=.5;
  function v(x,y,z,bb,s){ box.push(x,y,z); bar.push(bb); sh.push(s); }
  for (b=0;b<N;b++) for (i=0;i<S;i++){
    a0=i/S*6.2832; a1=(i+1)/S*6.2832;
    var x0=Math.cos(a0)*r, z0=Math.sin(a0)*r, x1=Math.cos(a1)*r, z1=Math.sin(a1)*r, l=.45+.4*Math.abs(Math.cos(a0*.5+.6)), bb=b/N;
    v(x0,0,z0,bb,l); v(x1,0,z1,bb,l); v(x1,1,z1,bb,l); v(x0,0,z0,bb,l); v(x1,1,z1,bb,l); v(x0,1,z0,bb,l);
    v(0,1,0,bb,1); v(x0,1,z0,bb,1); v(x1,1,z1,bb,1);
  }
  return mesh({aBox:[new Float32Array(box),3], aBar:[new Float32Array(bar),1], aShade:[new Float32Array(sh),1]});
})();
var coins = (function(){
  var N=MOBILE?220:480, p=new Float32Array(N*3), r=new Float32Array(N), i;
  for (i=0;i<N;i++){ p[i*3]=Math.random()*40-20; p[i*3+1]=Math.random()*30; p[i*3+2]=Math.random()*40-20; r[i]=Math.random(); }
  return mesh({aPos:[p,3], aRnd:[r,1]});
})();
var tCoin = (function(){
  var c = document.createElement('canvas'), x = c.getContext('2d'), sym = ['$', '\u20AC', '\u00A3', '\u00A5'], i, cx, cy, g;
  c.width = c.height = 256;
  for (i=0;i<4;i++){
    cx = (i%2)*128 + 64; cy = Math.floor(i/2)*128 + 64;
    g = x.createRadialGradient(cx-18, cy-18, 6, cx, cy, 60);
    g.addColorStop(0, '#fff3b0'); g.addColorStop(.6, '#f2b632'); g.addColorStop(1, '#9a6a10');
    x.fillStyle = g; x.beginPath(); x.arc(cx, cy, 58, 0, 6.2832); x.fill();
    x.lineWidth = 5; x.strokeStyle = '#ffe89a'; x.beginPath(); x.arc(cx, cy, 48, 0, 6.2832); x.stroke();
    x.fillStyle = '#6b4500'; x.font = 'bold 72px Arial, Helvetica, sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle';
    x.fillText(sym[i], cx, cy + 4);
  }
  var t = gl.createTexture(); gl.activeTexture(gl.TEXTURE0 + 5); gl.bindTexture(gl.TEXTURE_2D, t);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, c);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
  return t;
})();

var bills = (function(){
  var N=MOBILE?70:150, p=new Float32Array(N*3), r=new Float32Array(N), i;
  for (i=0;i<N;i++){ p[i*3]=Math.random()*36-18; p[i*3+1]=Math.random()*30; p[i*3+2]=Math.random()*36-18; r[i]=Math.random(); }
  return mesh({aPos:[p,3], aRnd:[r,1]});
})();
var tBill = (function(){
  /* Stylized play money: invented design, not a copy of any real banknote. */
  var c = document.createElement('canvas'), x = c.getContext('2d'), g, i;
  c.width = 256; c.height = 128;
  g = x.createLinearGradient(0, 0, 256, 128);
  g.addColorStop(0, '#0d5527'); g.addColorStop(.5, '#2fa35a'); g.addColorStop(1, '#0d5527');
  x.fillStyle = g; x.fillRect(0, 0, 256, 128);
  x.strokeStyle = '#b9f5c8'; x.lineWidth = 3; x.strokeRect(6, 6, 244, 116);
  x.lineWidth = 1; x.strokeRect(12, 12, 232, 104);
  x.fillStyle = '#c9ffd6'; x.beginPath(); x.ellipse(128, 64, 34, 42, 0, 0, 6.2832); x.fill();
  x.fillStyle = '#0d5527';
  x.beginPath(); x.arc(128, 52, 13, 0, 6.2832); x.fill();
  x.beginPath(); x.ellipse(128, 92, 24, 20, 0, Math.PI, 0); x.fill();
  x.fillStyle = '#eaffef'; x.textAlign = 'center'; x.textBaseline = 'middle';
  x.font = 'bold 26px Arial, Helvetica, sans-serif';
  [[38,30],[218,30],[38,98],[218,98]].forEach(function(q){ x.fillText('100', q[0], q[1]); });
  x.font = 'bold 9px Arial, Helvetica, sans-serif';
  x.fillText('PLAY', 62, 64); x.fillText('MONEY', 194, 64);
  var t = gl.createTexture(); gl.activeTexture(gl.TEXTURE0 + 6); gl.bindTexture(gl.TEXTURE_2D, t);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, c);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
  return t;
})();

/* ---------- audio textures ---------- */
var AW=256, HW=128, HH=64;
var aData = new Uint8Array(AW*4), hData = new Uint8Array(HW*HH*4);
var tAudio = dataTex(0, AW, 1, aData), tHist = dataTex(1, HW, HH, hData);
var bands = new Float32Array(AW);

/* ---------- audio engine ---------- */
var actx=null, analyser=null, srcNode=null, stream=null, audioEl=null, demo=null;
var freq = new Uint8Array(1024), wave = new Uint8Array(2048);
var sens = 1.2, bassAvg = 0, beatCool = 0, histPhase = 0, beatRaw = 0, agc = true, agcPeak = .5, agcGain = 1;

function ensureCtx(){
  if (!actx){
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) throw new Error('Web Audio is not supported in this browser.');
    actx = new AC(); analyser = actx.createAnalyser();
    analyser.fftSize = 2048; analyser.smoothingTimeConstant = 0.78;
  }
  if (actx.state === 'suspended') actx.resume();
}
function stopSource(){
  if (srcNode){ try{ srcNode.disconnect(); }catch(e){} srcNode = null; }
  if (stream){ stream.getTracks().forEach(function(t){ t.onended=null; t.stop(); }); stream = null; }
  if (audioEl){ audioEl.pause(); if (audioEl.src) URL.revokeObjectURL(audioEl.src); audioEl = null; }
  if (demo){ clearInterval(demo.timer); try{ demo.out.disconnect(); }catch(e){} demo = null; }
}
function say(t){ $('msg').textContent = t || ''; }
function started(){ $('start').classList.add('hide'); say(''); }
function fail(e){
  var m = (e && e.name === 'NotAllowedError') ? 'Permission was denied or the request was cancelled.'
        : (e && e.name === 'NotFoundError') ? 'No audio input device was found.'
        : (e && e.message) ? e.message : 'Could not start that source.';
  say(m);
}
var RAW = {echoCancellation:false, noiseSuppression:false, autoGainControl:false};
function useMic(deviceId){
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia){ say('Audio input needs HTTPS and a modern browser.'); return; }
  try{ ensureCtx(); }catch(e){ fail(e); return; }
  var c = {echoCancellation:false, noiseSuppression:false, autoGainControl:false};
  if (deviceId) c.deviceId = {exact:deviceId};
  navigator.mediaDevices.getUserMedia({audio:c}).then(function(s){
    stopSource(); stream = s; srcNode = actx.createMediaStreamSource(s); srcNode.connect(analyser);
    started(); listDevices(deviceId);
  }).catch(fail);
}
function listDevices(current){
  navigator.mediaDevices.enumerateDevices().then(function(list){
    var sel = $('devs'); sel.innerHTML = '';
    list.filter(function(d){ return d.kind === 'audioinput'; }).forEach(function(d, i){
      var o = document.createElement('option'); o.value = d.deviceId; o.textContent = d.label || ('Input ' + (i+1));
      if (d.deviceId === current) o.selected = true; sel.appendChild(o);
    });
    sel.style.display = sel.options.length > 1 ? 'block' : 'none';
  }).catch(function(){});
}
function useSystem(){
  try{ ensureCtx(); }catch(e){ fail(e); return; }
  navigator.mediaDevices.getDisplayMedia({video:true, audio:RAW, systemAudio:'include'}).then(function(s){
    if (!s.getAudioTracks().length){
      s.getTracks().forEach(function(t){ t.stop(); });
      say('No audio was shared. Pick a tab or screen and tick the "share audio" box.'); return;
    }
    stopSource(); stream = s;
    s.getVideoTracks().forEach(function(t){ t.enabled = false; });
    s.getAudioTracks()[0].onended = function(){ stopSource(); $('start').classList.remove('hide'); say('Sharing ended.'); };
    srcNode = actx.createMediaStreamSource(s); srcNode.connect(analyser); started();
  }).catch(fail);
}
function useFile(file){
  try{ ensureCtx(); }catch(e){ fail(e); return; }
  stopSource();
  audioEl = new Audio(); audioEl.src = URL.createObjectURL(file); audioEl.loop = true;
  srcNode = actx.createMediaElementSource(audioEl);
  srcNode.connect(analyser); srcNode.connect(actx.destination);
  audioEl.play().then(started).catch(function(){ say('That file could not be played.'); });
}
function useDemo(){
  try{ ensureCtx(); }catch(e){ fail(e); return; }
  stopSource();
  var out = actx.createGain(); out.gain.value = 0.5; out.connect(analyser); out.connect(actx.destination);
  demo = {out:out, step:0, next:actx.currentTime + 0.08, timer:0};
  var roots = [55, 55, 65.41, 49], arp = [1, 1.5, 2, 3, 2, 1.5, 2.4, 1.2];
  function tone(type, f0, f1, t, dur, vol){
    var o = actx.createOscillator(), g = actx.createGain(); o.type = type;
    o.frequency.setValueAtTime(f0, t); if (f1 !== f0) o.frequency.exponentialRampToValueAtTime(f1, t + dur*.6);
    g.gain.setValueAtTime(vol, t); g.gain.exponentialRampToValueAtTime(0.001, t + dur);
    o.connect(g); g.connect(out); o.start(t); o.stop(t + dur + .02);
  }
  demo.timer = setInterval(function(){
    if (!demo) return;
    while (demo.next < actx.currentTime + 0.25){
      var s = demo.step, t = demo.next, root = roots[(s >> 4) % 4];
      if (s % 4 === 0) tone('sine', 160, 42, t, .3, 1);
      if (s % 4 === 2) tone('square', 7000 + Math.random()*2000, 7000, t, .05, .07);
      if (s % 8 === 4) tone('triangle', 1800, 900, t, .12, .2);
      if (s % 2 === 0) tone('sawtooth', root, root, t, .16, .28);
      tone('triangle', root*4*arp[s % 8], root*4*arp[s % 8], t, .18, .13);
      if (s % 16 === 10) tone('sine', root*16, root*8, t, .5, .08);
      demo.step++; demo.next += 0.125;
    }
  }, 50);
  started();
}

function audioUpdate(dt){
  var i, x, i0, fr, v, sum=0, b=0, m=0, tr=0;
  if (analyser){ analyser.getByteFrequencyData(freq); analyser.getByteTimeDomainData(wave); }
  else { for(i=0;i<1024;i++) freq[i]=0; for(i=0;i<2048;i++) wave[i]=128; }
  var nyq = actx ? actx.sampleRate/2 : 24000;
  var maxBin = Math.min(1022, Math.floor(16000/nyq*1024)), peak = 0;
  for (i=1;i<=maxBin;i++) if (freq[i] > peak) peak = freq[i];
  peak /= 255; agcPeak = Math.max(peak, agcPeak*Math.pow(.88, dt));
  var want = agc ? Math.max(.6, Math.min(6, .82/Math.max(agcPeak, .06))) : 1;
  agcGain += (want - agcGain)*Math.min(1, dt*2);
  var gain = sens*agcGain;
  for (i=0;i<AW;i++){
    x = 1 + (maxBin-1)*Math.pow(i/(AW-1), 2.2); i0 = Math.floor(x); fr = x - i0;
    v = (freq[i0]*(1-fr) + freq[i0+1]*fr)/255;
    v = Math.min(1, v*gain*(0.8 + i/AW*0.7));
    bands[i] = v; sum += v;
    if (i < 29) b += v; else if (i < 98) m += v; else tr += v;
    aData[i*4] = v*255;
    aData[i*4+1] = Math.max(0, Math.min(255, 128 + (wave[i*8]-128)*gain));
  }
  b /= 29; m /= 69; tr /= 158;
  G.uBass += (b - G.uBass)*(b > G.uBass ? .6 : .15);
  G.uMid  += (m - G.uMid)*.3;
  G.uTreb += (tr - G.uTreb)*.3;
  G.uLevel += (sum/AW - G.uLevel)*.2;
  bassAvg += (b - bassAvg)*.04; beatCool -= dt;
  if (b > bassAvg*1.3 + .04 && b > .2 && beatCool <= 0){ beatRaw = 1; beatCool = .18; beats++; }
  beatRaw *= Math.pow(.02, dt); G.uBeat = beatRaw*(fx.calm ? .2 : 1);
  gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, tAudio);
  gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, AW, 1, gl.RGBA, gl.UNSIGNED_BYTE, aData);
  histPhase += dt*36; var n = 0, dirty = false;
  while (histPhase >= 1 && n++ < 4){
    histPhase -= 1; hData.copyWithin(HW*4, 0, HW*(HH-1)*4);
    for (i=0;i<HW;i++) hData[i*4] = (bands[i*2] + bands[i*2+1])*127.5;
    dirty = true;
  }
  if (histPhase >= 1) histPhase = 0;
  if (dirty){ gl.activeTexture(gl.TEXTURE1); gl.bindTexture(gl.TEXTURE_2D, tHist);
    gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, HW, HH, gl.RGBA, gl.UNSIGNED_BYTE, hData); }
}

/* ---------- modes ---------- */
var W=1, H=1, beats=0;
function cam(eye, target, fovDeg){
  var asp = W/H, f = fovDeg*Math.PI/180;
  if (asp < 1) f = Math.min(1.95, 2*Math.atan(Math.tan(f/2)/Math.max(asp, .45)*.8));
  G.uVP = M4.mul(M4.persp(f, asp, .1, 600), M4.look(eye, target, [0,1,0]));
}
function drawStars(m){ draw(pStar, stars, gl.POINTS, {uM: m || M4.id()}); }
function dim(c, k){ return [c[0]*k, c[1]*k, c[2]*k]; }

var modes = [
  { name:'NEON TERRAIN', decay:.82, zoom:1, draw:function(t){
      cam([Math.sin(t*.25)*2.5, 4.4 + G.uBass*.6, 13], [0, 2.8, -20], 60);
      var vp = G.uVP, hy = vp[1]*0 + vp[5]*2.8 + vp[9]*-1000 + vp[13], hw = vp[3]*0 + vp[7]*2.8 + vp[11]*-1000 + vp[15];
      draw(pSun, quad, gl.TRIANGLE_STRIP, {uHor: hy/hw*.5 + .5});
      drawStars();
      draw(pTerr, terrain, gl.LINES, {uPhase: histPhase});
  }},
  { name:'PARTICLE NEBULA', decay:.9, zoom:.985, draw:function(t){
      var r = 11 - G.uBass*1.5;
      cam([Math.sin(t*.2)*r, Math.sin(t*.13)*3, Math.cos(t*.2)*r], [0,0,0], 55);
      drawStars();
      draw(pNeb, nebula, gl.POINTS, {uM: M4.mul(M4.rotY(t*.1), M4.rotX(.35))});
  }},
  { name:'PLASMA ORB', decay:.88, zoom:.98, draw:function(t){
      cam([Math.sin(t*.3)*8.5, 1.5 + Math.sin(t*.2)*2, Math.cos(t*.3)*8.5], [0,0,0], 55);
      drawStars();
      var m = M4.rotY(t*.2);
      draw(pOrb, sphere.lines, gl.LINES, {uM:m, uScale:1, uBright:.6});
      draw(pOrb, sphere.points, gl.POINTS, {uM:m, uScale:1.02, uBright:1.1});
      draw(pOrb, sphere.lines, gl.LINES, {uM:M4.mul(M4.rotY(-t*.5), M4.rotX(1.2)), uScale:.45, uBright:.8});
      var e = [G.uBass, G.uMid, G.uTreb], cols = [G.uColA, G.uColB, G.uColC], i, s;
      for (i=0;i<3;i++){
        s = 3.8 + i*.7 + e[i]*1.8;
        m = M4.mul(M4.mul(M4.rotY(t*(.3+i*.2)), M4.rotX(.5 + i*1.1 + t*.15)), M4.scale(s,s,s));
        draw(pBasic, circle, gl.LINE_LOOP, {uM:m, uColor:dim(cols[i], .5 + e[i]*1.5), uFall:0});
      }
  }},
  { name:'SPECTRUM REACTOR', decay:.86, zoom:.99, draw:function(t){
      cam([Math.sin(t*.22)*14, 5 + Math.sin(t*.31)*2.5, Math.cos(t*.22)*14], [0,1.2,0], 55);
      var I = M4.id();
      drawStars();
      draw(pBasic, floor, gl.LINES, {uM:I, uColor:dim(G.uColA, .3 + G.uBeat*.3), uFall:.006});
      draw(pBars, bars, gl.TRIANGLES, {uM:I, uR:5, uH:1, uOff:0, uBright:1});
      draw(pBars, bars, gl.TRIANGLES, {uM:I, uR:5, uH:-.35, uOff:0, uBright:.35});
      draw(pBars, bars, gl.TRIANGLES, {uM:M4.rotY(t*.1), uR:8.5, uH:.55, uOff:.5, uBright:.6});
      draw(pWave, waveRing, gl.LINE_LOOP, {uM:M4.trans(0,1.2,0), uR:2.8 + G.uBass, uColor:G.uColC});
      draw(pWave, waveRing, gl.LINE_LOOP, {uM:M4.mul(M4.trans(0,1.2,0), M4.rotY(1.57)), uR:3.4 + G.uBass, uColor:dim(G.uColB,.7)});
      draw(pOrb, sphere.lines, gl.LINES, {uM:M4.mul(M4.trans(0,1.6,0), M4.rotY(t*.6)), uScale:.4, uBright:.9});
  }},
  { name:'WARP TUNNEL', decay:.7, zoom:.97, draw:function(){ draw(pTun, quad, gl.TRIANGLE_STRIP); }},
  { name:'FRACTAL CORE', decay:.75, zoom:1.01, draw:function(){ draw(pFrac, quad, gl.TRIANGLE_STRIP); }},
  { name:'BLOCK RIPPLE', tag:'BLOCKS', decay:.8, zoom:.995, draw:function(t){
      cam([Math.sin(t*.18)*24, 13 + Math.sin(t*.27)*4, Math.cos(t*.18)*24], [0,1.5,0], 55);
      drawStars();
      draw(pBlock, blocks, gl.TRIANGLES, {uM:M4.id()});
  }},
  { name:'LIQUID MOON', tag:'WATER', decay:.45, zoom:1, draw:function(){ draw(pWater, quad, gl.TRIANGLE_STRIP); }},
  { name:'AURORA SNOW', tag:'SNOW', decay:.8, zoom:1, draw:function(){
      cam([0, 2, 10], [0, 4, -10], 60);
      draw(pAurora, quad, gl.TRIANGLE_STRIP);
      draw(pSnow, snow, gl.POINTS);
  }},
  { name:'SMOKE SIGNAL', tag:'SMOKE', decay:.55, zoom:.995, draw:function(){ draw(pSmoke, quad, gl.TRIANGLE_STRIP); }},
  { name:'PIE SPIKE', tag:'PIE', decay:.8, zoom:.995, draw:function(t){
      cam([Math.sin(t*.2)*19, 10 + Math.sin(t*.29)*3, Math.cos(t*.2)*19], [0,2,0], 55);
      drawStars();
      var m = M4.rotY(t*.15), s = 12.5 + G.uBass*1.5;
      draw(pPie, pie, gl.TRIANGLES, {uM:m});
      draw(pCol, columns, gl.TRIANGLES, {uM:M4.rotY(-t*.3)});
      draw(pBasic, circle, gl.LINE_LOOP, {uM:M4.scale(3.1,1,3.1), uColor:dim(G.uColC, .4 + G.uBeat), uFall:0});
      draw(pBasic, circle, gl.LINE_LOOP, {uM:M4.scale(s,1,s), uColor:dim(G.uColA, .3 + G.uBeat*.5), uFall:0});
  }},
  { name:'CASH FLOW', tag:'MONEY', decay:.8, zoom:.995, draw:function(t){
      cam([Math.sin(t*.2)*18, 7 + Math.sin(t*.27)*2.5, Math.cos(t*.2)*18], [0,2.5,0], 55);
      var I = M4.id(), gold = [1,.75,.2];
      drawStars();
      draw(pBasic, floor, gl.LINES, {uM:I, uColor:dim(G.uColA, .22 + G.uBeat*.2), uFall:.006});
      draw(pStack, stacks, gl.TRIANGLES, {uM:I, uR:6, uOff:0, uMax:20});
      draw(pStack, stacks, gl.TRIANGLES, {uM:M4.rotY(.11), uR:10.5, uOff:.5, uMax:10});
      draw(pWave, waveRing, gl.LINE_LOOP, {uM:M4.trans(0,.6,0), uR:3 + G.uBass, uColor:gold});
      draw(pBill, bills, gl.POINTS, {tBill:6});
      draw(pCoin, coins, gl.POINTS, {tCoin:5});
  }},
  { name:'TRIP PLANE', tag:'TRIP', decay:.85, zoom:.98,
    st:{roll:0, target:0, scheme:0, hue:0, hueT:0, twist:0, twistT:.6, timer:0, beatsAt:0, invT:9, last:0},
    inv:function(){ var k = Math.min(1, this.st.invT/1.2); return Math.pow(Math.sin(Math.PI*k), 2)*.9; },
    draw:function(t){
      var S = this.st, dt = Math.min(.05, Math.max(0, t - S.last)); S.last = t;
      S.timer += dt; S.invT += dt;
      if (beats - S.beatsAt >= 8 || S.timer > 7){
        S.beatsAt = beats; S.timer = 0; S.invT = 0;
        S.target += Math.PI; S.scheme = (S.scheme + 1) % 3;
        S.hueT = Math.random(); S.twistT = (Math.random()*2 - 1)*2.6;
        var np = pal; while (np === pal) np = Math.floor(Math.random()*PALS.length); pal = np;
      }
      var e = Math.min(1, dt*2.5);
      S.roll += (S.target - S.roll)*e; S.hue += (S.hueT - S.hue)*e; S.twist += (S.twistT - S.twist)*Math.min(1, dt*1.2);
      cam([Math.sin(t*.4)*1.5, Math.sin(t*.3), 13], [0, 0, -20], 66 + G.uBass*16);
      var X = {uPhase:histPhase, uVar:S.scheme, uSide:1, uTwist:S.twist, uRoll:S.roll, uGap:6, uHue:S.hue};
      draw(pTrip, terrain, gl.LINES, X);
      X.uSide = -1; draw(pTrip, terrain, gl.LINES, X);
      if (S.scheme === 1){
        X.uRoll = S.roll + Math.PI/2; X.uGap = 12; draw(pTrip, terrain, gl.LINES, X);
        X.uSide = 1; draw(pTrip, terrain, gl.LINES, X);
      }
  }}
];
var cur = Math.max(0, Math.min(modes.length-1, DEFAULT_MODE)), auto = false, autoT = 0;

/* ---------- palettes and effects ---------- */
var PALS = [
  [[0,.9,1],[1,0,.8],[1,.9,.2]],
  [[.3,.25,1],[1,.2,.35],[1,.8,.3]],
  [[0,1,.4],[.1,.6,1],[.9,1,.6]],
  [[1,.35,0],[1,0,.3],[1,.9,.4]],
  [[.3,.6,1],[.7,.9,1],[1,1,1]],
  [[.55,0,1],[0,.8,1],[1,.3,.9]]
];
var pal = 0;
var REDUCED = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
var FX = [['TRAILS','trails',false],['MIRROR','kal',false],['RGB','rgb',true],['SCAN','scan',true],['GLITCH','glitch',true],['SHARP','sharp',false],['CALM','calm',REDUCED]];
var fx = {}, fxBtn = {}, rndEvery = 0, rndT = 0;

/* ---------- render loop ---------- */
var rtScene = makeRT(), rtA = makeRT(), rtB = makeRT();
var qMode = 'auto', qScale = MOBILE ? .75 : .9, fpsAcc = 0, fpsN = 0, noRaise = 0;
function resize(){
  var sc = qMode === 'auto' ? qScale : (qMode === 'low' ? .5 : qMode === 'med' ? .75 : 1);
  var dpr = Math.min(window.devicePixelRatio || 1, 2)*sc;
  W = Math.max(2, Math.floor(canvas.clientWidth*dpr)); H = Math.max(2, Math.floor(canvas.clientHeight*dpr));
  canvas.width = W; canvas.height = H; G.uRes = [W, H];
  sizeRT(rtScene, W, H); sizeRT(rtA, W, H); sizeRT(rtB, W, H);
}
window.addEventListener('resize', resize); resize();

var last = 0, rot = 0;
function frame(now){
  requestAnimationFrame(frame);
  var raw = (now - last)/1000 || .016;
  var dt = Math.min(.05, raw); last = now;
  if (qMode === 'auto' && raw < .25){
    fpsAcc += raw; fpsN++;
    if (fpsAcc >= 2){
      var fps = fpsN/fpsAcc; fpsAcc = 0; fpsN = 0;
      if (fps < 42 && qScale > .4){ qScale = Math.max(.4, qScale*.8); noRaise = now + 20000; resize(); }
      else if (fps > 57 && qScale < 1 && now > noRaise){ qScale = Math.min(1, qScale*1.12); resize(); }
    }
  }
  G.uTime += dt; audioUpdate(dt); G.uT2 += dt*(1 + G.uLevel*3);
  var i, k, P = PALS[pal], keys = ['uColA','uColB','uColC'];
  for (k=0;k<3;k++) for (i=0;i<3;i++) G[keys[k]][i] += (P[k][i] - G[keys[k]][i])*.05;
  if (rndEvery > 0){ rndT += dt; if (rndT >= rndEvery) randomize(); }
  else if (auto){ autoT += dt; if (autoT > 18){ setMode((cur+1) % modes.length); } }

  var M = modes[cur];
  gl.viewport(0,0,W,H);
  gl.bindFramebuffer(gl.FRAMEBUFFER, rtScene.fb);
  gl.clearColor(0,0,0,1); gl.clear(gl.COLOR_BUFFER_BIT);
  gl.disable(gl.DEPTH_TEST); gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE);
  M.draw(G.uTime);
  gl.disable(gl.BLEND);

  rot = Math.sin(G.uTime*.3)*.004;
  gl.bindFramebuffer(gl.FRAMEBUFFER, rtB.fb);
  bindTex(2, rtScene.tex); bindTex(3, rtA.tex);
  draw(pComp, quad, gl.TRIANGLE_STRIP, {tScene:2, tPrev:3, uDecay: fx.trails ? M.decay : 0,
    uZoom: M.zoom - G.uBeat*.012, uRot: rot});

  gl.bindFramebuffer(gl.FRAMEBUFFER, null);
  bindTex(2, rtB.tex);
  draw(pFinal, quad, gl.TRIANGLE_STRIP, {tMain:2, uKal:fx.kal?1:0, uRgb:fx.rgb?1:0, uScan:fx.scan?1:0, uGlitch:(fx.glitch && !fx.calm)?1:0, uSharp:fx.sharp?1:0,
    uInvert:(M.inv && !fx.calm) ? M.inv() : 0});
  var tmp = rtA; rtA = rtB; rtB = tmp;
}

/* ---------- UI ---------- */
function setMode(i){
  cur = i; autoT = 0; save(); $('modeName').textContent = '// ' + modes[i].name;
  Array.prototype.forEach.call($('modes').children, function(b, n){ b.classList.toggle('on', n === i); });
}
modes.forEach(function(m, i){
  var b = document.createElement('button'); b.textContent = (i < 10 ? ((i+1) % 10) + ' ' : '') + (m.tag || m.name.split(' ')[1]);
  b.title = m.name; b.onclick = function(){ setMode(i); }; $('modes').appendChild(b);
});
FX.forEach(function(f){
  fx[f[1]] = f[2];
  var b = document.createElement('button'); b.textContent = f[0]; b.className = 'fx' + (f[2] ? ' on' : '');
  fxBtn[f[1]] = b;
  b.onclick = function(){ setFx(f[1], !fx[f[1]]); }; $('fxs').appendChild(b);
});
function setFx(k, v){ fx[k] = v; fxBtn[k].classList.toggle('on', v); save(); }
var ready = false;
function save(){
  if (!ready) return;
  try{ localStorage.setItem('hyperwave', JSON.stringify({mode:cur, pal:pal, fx:fx, sens:sens, q:qMode, agc:agc})); }catch(e){}
}
function setAgc(v){ agc = v; $('bAgc').classList.toggle('on', v); save(); }
function randomize(){
  var n = cur; while (modes.length > 1 && n === cur) n = Math.floor(Math.random()*modes.length);
  setMode(n); rndT = 0;
  var p = pal; while (p === pal) p = Math.floor(Math.random()*PALS.length); pal = p;
  setFx('kal', Math.random() < .25);
  setFx('rgb', Math.random() < .7); setFx('scan', Math.random() < .5); setFx('glitch', !fx.calm && Math.random() < .6);
  save();
}
function nextPal(){ pal = (pal+1) % PALS.length; save(); }
function toggleAuto(){ auto = !auto; autoT = 0; $('bAuto').classList.toggle('on', auto); }
function toggleFull(){
  var d = document, e = d.documentElement;
  if (d.fullscreenElement || d.webkitFullscreenElement) (d.exitFullscreen || d.webkitExitFullscreen).call(d);
  else if (e.requestFullscreen) e.requestFullscreen(); else if (e.webkitRequestFullscreen) e.webkitRequestFullscreen();
}
$('bRnd').onclick = randomize;
$('rtime').onchange = function(){ rndEvery = parseFloat(this.value) || 0; rndT = 0; };
$('bPal').onclick = nextPal; $('bAuto').onclick = toggleAuto; $('bFull').onclick = toggleFull;
$('bSrc').onclick = function(){ $('start').classList.remove('hide'); };
$('sens').oninput = function(){ sens = parseFloat(this.value); save(); };
$('bAgc').onclick = function(){ setAgc(!agc); };
$('qual').onchange = function(){ qMode = this.value; fpsAcc = 0; fpsN = 0; resize(); save(); };
canvas.addEventListener('webglcontextlost', function(e){ e.preventDefault(); });
canvas.addEventListener('webglcontextrestored', function(){ location.reload(); });
$('sMic').onclick = function(){ useMic(''); };
$('devs').onchange = function(){ useMic(this.value); };
$('sSys').onclick = useSystem;
$('sFile').onclick = function(){ $('file').click(); };
$('file').onchange = function(){ if (this.files[0]) useFile(this.files[0]); this.value = ''; };
$('sDemo').onclick = useDemo;
$('start').addEventListener('click', function(e){ if (e.target === this && (srcNode || demo)) this.classList.add('hide'); });
if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) $('sSys').style.display = 'none';
if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia){
  $('sMic').style.display = 'none';
  if (!window.isSecureContext) say('Live input needs HTTPS. File and demo modes still work.');
}
window.addEventListener('dragover', function(e){ e.preventDefault(); });
window.addEventListener('drop', function(e){ e.preventDefault(); var f = e.dataTransfer.files[0]; if (f) useFile(f); });
window.addEventListener('keydown', function(e){
  if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') return;
  var k = e.key.toLowerCase();
  if (/^[0-9]$/.test(k)){ var n = k === '0' ? 9 : parseInt(k,10)-1; if (n < modes.length) setMode(n); }
  else if (k === ' '){ e.preventDefault(); setMode((cur+1) % modes.length); }
  else if (k === 'f') toggleFull();
  else if (k === 'p' || k === 'c') nextPal();
  else if (k === 'a') toggleAuto();
  else if (k === 'r') randomize();
});
var idleT = 0;
function wake(){ document.body.classList.remove('idle'); clearTimeout(idleT);
  idleT = setTimeout(function(){ if ($('start').classList.contains('hide')) document.body.classList.add('idle'); }, 3500); }
['mousemove','mousedown','touchstart','keydown'].forEach(function(ev){ window.addEventListener(ev, wake, {passive:true}); });

var saved = null;
try{ saved = JSON.parse(localStorage.getItem('hyperwave') || 'null'); }catch(e){}
if (saved && typeof saved === 'object'){
  if (typeof saved.mode === 'number') cur = Math.max(0, Math.min(modes.length-1, saved.mode|0));
  if (typeof saved.pal === 'number') pal = Math.max(0, Math.min(PALS.length-1, saved.pal|0));
  if (saved.fx) Object.keys(fxBtn).forEach(function(k){ if (typeof saved.fx[k] === 'boolean') setFx(k, saved.fx[k]); });
  if (typeof saved.sens === 'number' && saved.sens >= .3 && saved.sens <= 4){ sens = saved.sens; $('sens').value = sens; }
  if (/^(auto|low|med|high)$/.test(saved.q)){ qMode = saved.q; $('qual').value = qMode; resize(); }
  if (typeof saved.agc === 'boolean') setAgc(saved.agc);
}
/* optional URL switches: ?mode=3&auto=1&demo=1 */
var q = new URLSearchParams(location.search);
if (q.has('mode')) cur = Math.max(0, Math.min(modes.length-1, parseInt(q.get('mode'),10) - 1 || 0));
if (q.get('auto') === '1') toggleAuto();
setMode(cur); ready = true;
if (q.get('demo') === '1') useDemo();
if (gl.getParameter(gl.MAX_VERTEX_TEXTURE_IMAGE_UNITS) < 1) say('This GPU lacks vertex textures; some 3D modes will look flat.');
wake(); requestAnimationFrame(frame);
})();
</script>
</body>
</html>
