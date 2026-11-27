var BamstayReflectiveCard=(()=>{var I=Object.defineProperty;var oe=Object.getOwnPropertyDescriptor;var ce=Object.getOwnPropertyNames;var ne=Object.prototype.hasOwnProperty;var le=(t,e)=>{for(var i in e)I(t,i,{get:e[i],enumerable:!0})},se=(t,e,i,c)=>{if(e&&typeof e=="object"||typeof e=="function")for(let o of ce(e))!ne.call(t,o)&&o!==i&&I(t,o,{get:()=>e[o],enumerable:!(c=oe(e,o))||c.enumerable});return t};var fe=t=>se(I({},"__esModule",{value:!0}),t);var pe={};le(pe,{createReflectiveCard:()=>me});var ue=`#version 300 es
in vec2 aPosition;
out vec2 vUv;
void main() {
  vUv = aPosition * 0.5 + 0.5;
  gl_Position = vec4(aPosition, 0.0, 1.0);
}`,ve=`#version 300 es
precision highp float;
in vec2 vUv;
out vec4 fragColor;
uniform sampler2D uEnv;
uniform vec2 uEnvSize;
uniform vec2 uSize;
uniform float uRadius;
uniform float uScale;
uniform mat3 uRotate;
uniform float uCapture;
uniform float uBlur;
uniform float uRough;
uniform float uMetal;
uniform vec3 uTint;
uniform float uGray;
uniform float uWarp;
uniform float uWarpScale;
uniform float uShine;
uniform float uBevel;
uniform float uGlare;
uniform vec2 uPointer;
uniform float uTheme;

const float VIEW = ${900 .toFixed(1)};

float hash(vec2 p) {
  vec3 p3 = fract(vec3(p.xyx) * 0.1031);
  p3 += dot(p3, p3.yzx + 33.33);
  return fract((p3.x + p3.y) * p3.z);
}
vec2 hash2(vec2 p) {
  vec3 p3 = fract(vec3(p.xyx) * vec3(0.1031, 0.103, 0.0973));
  p3 += dot(p3, p3.yzx + 33.33);
  return fract((p3.xx + p3.yz) * p3.zy) * 2.0 - 1.0;
}
vec3 gradientNoise(vec2 p) {
  vec2 i = floor(p), f = fract(p);
  vec2 u = f * f * f * (f * (f * 6.0 - 15.0) + 10.0);
  vec2 du = 30.0 * f * f * (f * (f - 2.0) + 1.0);
  vec2 ga = hash2(i), gb = hash2(i + vec2(1.0, 0.0));
  vec2 gc = hash2(i + vec2(0.0, 1.0)), gd = hash2(i + vec2(1.0, 1.0));
  float va = dot(ga, f), vb = dot(gb, f - vec2(1.0, 0.0));
  float vc = dot(gc, f - vec2(0.0, 1.0)), vd = dot(gd, f - vec2(1.0, 1.0));
  float k = va - vb - vc + vd;
  float value = va + u.x * (vb - va) + u.y * (vc - va) + u.x * u.y * k;
  vec2 slope = ga + u.x * (gb - ga) + u.y * (gc - ga) + u.x * u.y * (ga - gb - gc + gd) + du * (u.yx * k + vec2(vb, vc) - va);
  return vec3(value, slope);
}
float valueNoise(vec2 p) {
  vec2 i = floor(p), f = fract(p);
  vec2 u = f * f * (3.0 - 2.0 * f);
  float a = hash(i), b = hash(i + vec2(1.0, 0.0));
  float c = hash(i + vec2(0.0, 1.0)), d = hash(i + vec2(1.0, 1.0));
  return mix(mix(a, b, u.x), mix(c, d, u.x), u.y);
}
float erf(float x) {
  float x2 = x * x;
  return sign(x) * sqrt(1.0 - exp(-x2 * (1.2732395 + 0.147 * x2) / (1.0 + 0.147 * x2)));
}
float band(float x, float halfWidth, float sigma) {
  float s = 1.4142136 * max(sigma, 0.0001);
  return 0.5 * (erf((x + halfWidth) / s) - erf((x - halfWidth) / s));
}
float strip(vec2 q, vec2 center, vec2 dir, float halfWidth, vec2 sigma) {
  vec2 normal = vec2(-dir.y, dir.x);
  return band(dot(q - center, normal), halfWidth, length(sigma * normal));
}
const vec2 SWEEP = vec2(0.5, 0.86);
float softbox(vec2 q, vec2 sigma) {
  float key = strip(q, vec2(-0.1, -0.16), normalize(SWEEP), 0.022, sigma + 0.018);
  float top = band(q.y + 0.6, 0.12, sigma.y + 0.05);
  float side = band(q.x - 0.46, 0.05, sigma.x + 0.05);
  return key + top * 0.8 + side * 0.35;
}
float room(vec2 q, vec2 sigma) {
  float fall = smoothstep(-0.55, 0.5, q.y);
  float flag = strip(q, vec2(0.24, -0.02), normalize(SWEEP), 0.09, sigma + 0.08);
  return mix(0.85, 0.12, fall) * (1.0 - 0.6 * flag);
}
vec3 toLinear(vec3 c) { return pow(max(c, 0.0), vec3(2.2)); }

void main() {
  vec2 p = vec2(vUv.x - 0.5, 0.5 - vUv.y) * uSize;
  vec2 halfSize = uSize * 0.5;
  float r = min(uRadius, min(halfSize.x, halfSize.y));
  vec2 corner = abs(p) - halfSize + r;
  vec2 side = vec2(p.x >= 0.0 ? 1.0 : -1.0, p.y >= 0.0 ? 1.0 : -1.0);
  float d;
  vec2 outward;
  if (corner.x > 0.0 && corner.y > 0.0) {
    d = length(corner) - r;
    outward = normalize(corner) * side;
  } else if (corner.x > corner.y) {
    d = corner.x - r;
    outward = vec2(side.x, 0.0);
  } else {
    d = corner.y - r;
    outward = vec2(0.0, side.y);
  }
  float coverage = clamp(0.5 - d * uScale, 0.0, 1.0);

  float chamferWidth = min(uBevel, max(r, 1.0));
  float chamfer = chamferWidth > 0.01 ? 1.0 - smoothstep(0.0, chamferWidth, -d) : 0.0;
  vec2 slope = outward * chamfer;

  vec2 wp = p / (220.0 * uWarpScale);
  vec3 w1 = gradientNoise(wp);
  vec3 w2 = gradientNoise(wp * 2.07 + 13.7);
  vec2 ripple = (w1.yz + w2.yz * 0.5) * uWarp;
  slope += ripple * 0.008;

  float grain = valueNoise(vec2(p.x * 0.008, p.y * 0.55)) * 0.45 + valueNoise(vec2(p.x * 0.019 + 3.7, p.y * 0.23)) * 0.35 + valueNoise(vec2(p.x * 0.004 + 9.2, p.y * 0.09)) * 0.2;
  float brush = uRough * uRough;
  slope.y += (grain - 0.5) * brush * 0.004;

  vec3 normal = uRotate * normalize(vec3(slope, 1.0));
  vec3 position = uRotate * vec3(p, 0.0);
  vec3 view = normalize(position - vec3(0.0, 0.0, VIEW));
  vec3 bounce = reflect(view, normal);
  vec2 q = bounce.xy / max(bounce.z, 0.2);

  vec2 footprint = fwidth(q);
  vec2 sigma = sqrt(vec2(uBlur / VIEW) * vec2(uBlur / VIEW) + footprint * footprint * 0.5);
  sigma += vec2(0.004, 0.05) * uRough;

  vec3 scene = vec3(room(q, sigma));
  scene *= 1.0 + (grain - 0.5) * brush * 0.3;

  vec2 toPointer = (uPointer - p) / (120.0 + uBlur * 4.0);
  vec2 spread = toPointer * vec2(1.0, 1.0 / (1.0 + 2.5 * uRough));
  float reach = dot(spread, spread);
  float glint = max(1.0 + 3.0 * dot(slope, toPointer), 0.0);
  float glare = (exp(-reach * 1.6) + exp(-reach * 0.35) * 0.15) * glint * uGlare * (1.0 + 0.8 * (grain - 0.5) * brush);
  float highlight = (softbox(q, sigma) * uShine + glare) * mix(0.4, 1.0, uMetal);

  vec3 dark = vec3(0.005, 0.005, 0.006) + uTint * (scene * 0.05 * uMetal + highlight * 0.36);
  vec3 light = uTint * (vec3(0.83, 0.83, 0.85) * (1.0 - 0.45 * uMetal * (1.0 - clamp(scene, 0.0, 1.0))) + highlight * 0.35);
  vec3 color = mix(dark, light, uTheme);
  color = min(color, 0.7) + 0.3 * (1.0 - exp(-max(color - 0.7, 0.0) / 0.3));
  color = pow(clamp(color, 0.0, 1.0), vec3(1.0 / 2.2));

  color += (hash(gl_FragCoord.xy) - 0.5) / 255.0;
  color = clamp(color, 0.0, 1.0);
  fragColor = vec4(color * coverage, coverage);
}`,s=(t,e,i)=>Math.min(i,Math.max(e,t)),de=t=>{let e=String(t||"").trim(),i=/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(e);if(i){let o=i[1].length===3?i[1].replace(/./g,r=>r+r):i[1];return[0,2,4].map(r=>parseInt(o.slice(r,r+2),16)/255)}let c=/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i.exec(e);return c?[c[1],c[2],c[3]].map(o=>s(parseFloat(o)/255,0,1)):[1,1,1]},ee=(t,e,i)=>{let c=t.createShader(e);return t.shaderSource(c,i),t.compileShader(c),t.getShaderParameter(c,t.COMPILE_STATUS)?c:(console.error(t.getShaderInfoLog(c)),t.deleteShader(c),null)};function he(t){let e=t.getContext("webgl2",{alpha:!0,premultipliedAlpha:!0,antialias:!1,depth:!1,stencil:!1,powerPreference:"default"});if(!e)return null;let i=ee(e,e.VERTEX_SHADER,ue),c=ee(e,e.FRAGMENT_SHADER,ve);if(!i||!c)return null;let o=e.createProgram();if(e.attachShader(o,i),e.attachShader(o,c),e.bindAttribLocation(o,0,"aPosition"),e.linkProgram(o),e.deleteShader(i),e.deleteShader(c),!e.getProgramParameter(o,e.LINK_STATUS))return console.error(e.getProgramInfoLog(o)),e.deleteProgram(o),null;let r={},P=e.getProgramParameter(o,e.ACTIVE_UNIFORMS);for(let l=0;l<P;l++){let v=e.getActiveUniform(o,l);v&&(r[v.name]=e.getUniformLocation(o,v.name))}let p=e.createVertexArray();e.bindVertexArray(p);let g=e.createBuffer();e.bindBuffer(e.ARRAY_BUFFER,g),e.bufferData(e.ARRAY_BUFFER,new Float32Array([-1,-1,3,-1,-1,3]),e.STATIC_DRAW),e.enableVertexAttribArray(0),e.vertexAttribPointer(0,2,e.FLOAT,!1,0,0),e.disable(e.BLEND),e.disable(e.DEPTH_TEST);let u=e.createTexture();e.bindTexture(e.TEXTURE_2D,u),e.texImage2D(e.TEXTURE_2D,0,e.RGBA,1,1,0,e.RGBA,e.UNSIGNED_BYTE,new Uint8Array([0,0,0,255]));let d=new Float32Array(9);return{render:({width:l,height:v,rotateX:w,rotateY:y,glare:b,pointerX:L,pointerY:W,settings:f,scale:A})=>{let S=Math.cos(w),E=Math.sin(w),m=Math.cos(y),T=Math.sin(y);d.set([m,E*T,-S*T,0,S,E,T,-E*m,S*m]),e.viewport(0,0,t.width,t.height),e.useProgram(o),e.activeTexture(e.TEXTURE0),e.bindTexture(e.TEXTURE_2D,u),e.uniform1i(r.uEnv,0),e.uniform2f(r.uEnvSize,1,1),e.uniform2f(r.uSize,l,v),e.uniform1f(r.uRadius,f.radius),e.uniform1f(r.uScale,A),e.uniformMatrix3fv(r.uRotate,!1,d),e.uniform1f(r.uCapture,0),e.uniform1f(r.uBlur,f.blurStrength),e.uniform1f(r.uRough,f.roughness),e.uniform1f(r.uMetal,f.metalness),e.uniform3fv(r.uTint,f.tint),e.uniform1f(r.uGray,f.grayscale),e.uniform1f(r.uWarp,f.warp),e.uniform1f(r.uWarpScale,f.warpScale),e.uniform1f(r.uShine,f.shine),e.uniform1f(r.uBevel,f.bevel),e.uniform1f(r.uGlare,b),e.uniform2f(r.uPointer,L,W),e.uniform1f(r.uTheme,f.theme),e.drawArrays(e.TRIANGLES,0,3)},dispose:()=>{e.isContextLost()||(e.deleteTexture(u),e.deleteBuffer(g),e.deleteVertexArray(p),e.deleteProgram(o))}}}function me(t,e={}){var V,k,$,G,X,O,H,Y,K,j,J;let i={theme:e.theme==="light"?1:0,tint:de(e.tint||"#ffffff").map(a=>Math.pow(a,2.2)),metalness:s((V=e.metalness)!=null?V:1,0,1),roughness:s((k=e.roughness)!=null?k:.3,0,1),blurStrength:s(($=e.blurStrength)!=null?$:6,0,40),grayscale:s((G=e.grayscale)!=null?G:1,0,1),warp:s((X=e.warp)!=null?X:.6,0,2),warpScale:s((O=e.warpScale)!=null?O:1,.2,4),shine:s((H=e.shine)!=null?H:1,0,3),bevel:s((Y=e.bevel)!=null?Y:3,0,16),glare:s((K=e.glare)!=null?K:.5,0,1),enableTilt:e.enableTilt!==!1,tiltStrength:s((j=e.tiltStrength)!=null?j:12,0,30),radius:Math.max(0,(J=e.radius)!=null?J:24)},c=e.width||320,o=e.height||500,r=window.matchMedia("(prefers-reduced-motion: reduce)").matches;t.classList.add("reflective-card"),t.classList.add(i.theme===1?"reflective-card--light":"reflective-card--dark"),t.style.setProperty("--rc-width",typeof c=="number"?`${c}px`:c),t.style.setProperty("--rc-height",typeof o=="number"?`${o}px`:o),t.style.setProperty("--rc-radius",`${i.radius}px`),t.style.setProperty("--rc-pad",`${Math.round(s(i.radius*.8,16,22))}px`),t.style.setProperty("--rc-tile-radius",`${Math.round(s(i.radius*.5,8,14))}px`),t.innerHTML=`
    <div class="reflective-card__body">
      <canvas class="reflective-card__canvas" aria-hidden="true"></canvas>
      <div class="reflective-card__content">
        <div class="reflective-card__face reflective-card__front">${e.front||""}</div>
        <div class="reflective-card__face reflective-card__back">${e.back||""}</div>
      </div>
      <span class="reflective-card__rim"></span>
    </div>`;let P=t.querySelector(".reflective-card__body"),p=t.querySelector(".reflective-card__canvas"),g=he(p);g||t.classList.add("reflective-card--no-webgl");let u={p:0,v:0,target:0},d={p:0,v:0,target:0},h={p:0,target:0},R={x:0,y:0},l={width:0,height:0,scale:1},v=0,w=0,y=!0,b=e.intro===!1||r?1:0,L=performance.now(),W=b<1?performance.now()+1400:0,f=!1,A=()=>{let a=i.enableTilt&&!r?i.tiltStrength:0;t.style.setProperty("--rc-rotate-x",`${(d.p*a).toFixed(3)}deg`),t.style.setProperty("--rc-rotate-y",`${(-u.p*a).toFixed(3)}deg`);let n=1-Math.pow(1-b,3);t.style.setProperty("--rc-presence",n.toFixed(4)),t.style.setProperty("--rc-lift",`${((1-n)*14).toFixed(2)}px`)},S=()=>{l.width=P.offsetWidth,l.height=P.offsetHeight,l.scale=Math.min(window.devicePixelRatio||1,2);let a=Math.max(1,Math.round(l.width*l.scale)),n=Math.max(1,Math.round(l.height*l.scale));(p.width!==a||p.height!==n)&&(p.width=a,p.height=n),m()},E=a=>{if(v=0,f)return;let n=Math.min(.05,(a-w)/1e3||0);w=a;let x=a<W,z=x?24:120,re=x?9:16,Q=Math.max(1,Math.ceil(n/(1/120))),Z=n/Q;for(let _=0;_<Q;_++)for(let M of[u,d])M.v+=(z*(M.target-M.p)-re*M.v)*Z,M.p+=M.v*Z;let ae=h.target>h.p?.18:x?.9:.45;h.p+=(h.target-h.p)*(1-Math.exp(-n/ae)),b<1&&(b=s((a-L)/650,0,1));let ie=Math.abs(u.target-u.p)>5e-4||Math.abs(d.target-d.p)>5e-4||Math.abs(u.v)>5e-4||Math.abs(d.v)>5e-4||Math.abs(h.target-h.p)>.002||b<1;if(A(),g&&y&&l.width){let _=(i.enableTilt&&!r?i.tiltStrength:0)*Math.PI/180;g.render({width:l.width,height:l.height,rotateX:d.p*_,rotateY:-u.p*_,glare:i.glare*h.p,pointerX:R.x,pointerY:R.y,settings:i,scale:p.width/Math.max(1,l.width)})}ie&&y&&!document.hidden&&(v=requestAnimationFrame(E))},m=()=>{v||f||!y||document.hidden||(w=performance.now(),v=requestAnimationFrame(E))},T=(a,n,x=!0)=>{u.target=s(a,-1,1),d.target=s(n,-1,1),h.target=x?1:0,m()},q=a=>{let n=t.getBoundingClientRect();if(!n.width||!n.height)return;let x=(a.clientX-n.left)/n.width*2-1,z=(a.clientY-n.top)/n.height*2-1;R.x=x*l.width*.5,R.y=z*l.height*.5,T(x,z)},te=()=>T(0,0,!1),B=a=>{a.pointerType==="mouse"&&q(a)},F=a=>{a.pointerType==="mouse"&&q(a)},U=a=>{a.pointerType==="mouse"&&te()},N=()=>m();t.addEventListener("pointerenter",B),t.addEventListener("pointermove",F),t.addEventListener("pointerleave",U),document.addEventListener("visibilitychange",N);let C=new ResizeObserver(()=>S());C.observe(P);let D=new IntersectionObserver(a=>{y=a.some(n=>n.isIntersecting),m()});return D.observe(t),S(),A(),m(),{flip(a){t.classList.toggle("is-flipped",!!a),m()},destroy(){f=!0,cancelAnimationFrame(v),C.disconnect(),D.disconnect(),document.removeEventListener("visibilitychange",N),t.removeEventListener("pointerenter",B),t.removeEventListener("pointermove",F),t.removeEventListener("pointerleave",U),g==null||g.dispose()}}}return fe(pe);})();
