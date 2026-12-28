/* The live sky: a small ray-marched cloud field drawn at low resolution and scaled up.
   window.Sky.set({night,height,travel,active}) is driven by main.js. */
(() => {
'use strict';
const cv = document.getElementById('sky');
const S = window.Sky = { night: 0, height: 2.3, travel: 0, active: true, still: false, ok: false };
if (!cv) return;
const gl = cv.getContext('webgl', { antialias: false, alpha: false, powerPreference: 'high-performance' });
if (!gl) return;

const VS = 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}';
const FS = `precision highp float;
uniform vec2 R;uniform float T,N,H,Z,K;uniform vec2 M;uniform sampler2D tx;
float noise(vec3 x){vec3 p=floor(x),f=fract(x);f=f*f*(3.-2.*f);
  vec2 uv=p.xy+vec2(37.,239.)*p.z+f.xy;vec2 g=texture2D(tx,(uv+.5)/256.).yx;return mix(g.x,g.y,f.z);}
float shape(vec3 p){return -p.y-1.05+2.7*(noise(vec3(p.x*.3,3.,p.z*.3))-.38);}
float map5(vec3 p){vec3 q=p*1.5-vec3(T*.12,-T*.03,0.);
  float f=.5*noise(q);q*=2.02;f+=.25*noise(q);q*=2.03;f+=.125*noise(q);q*=2.01;f+=.0625*noise(q);q*=2.02;f+=.031*noise(q);
  return clamp(1.6*(shape(p)+1.75*f),0.,1.);}
float map3(vec3 p){vec3 q=p*1.5-vec3(T*.12,-T*.03,0.);
  float f=.5*noise(q);q*=2.02;f+=.25*noise(q);q*=2.03;f+=.18*noise(q);return clamp(1.6*(shape(p)+1.75*f),0.,1.);}
void main(){
  vec2 uv=(2.*gl_FragCoord.xy-R)/R.y;
  float y=gl_FragCoord.y/R.y;
  vec3 top=mix(vec3(.05,.67,.93),vec3(.004,.05,.17),N), hor=mix(vec3(.86,.96,1.),vec3(.01,.30,.82),N);
  vec3 sky=mix(hor,top,smoothstep(.22,1.05,y));
  vec3 ro=vec3(0.,H,Z+T*.10);
  vec3 rd=normalize(vec3(uv.x+M.x*.05,uv.y+.02+M.y*.03,1.75));
  vec3 sun=normalize(vec3(-.7,.55,.35));
  vec3 lit=mix(vec3(1.,1.,1.),vec3(.38,.66,1.),N), sha=mix(vec3(.36,.66,.92),vec3(.0,.09,.36),N);
  float part=K*exp(-dot(uv-M,uv-M)*7.);
  vec4 sum=vec4(0.);
  float jit=fract(sin(dot(gl_FragCoord.xy,vec2(12.9898,78.233)))*43758.5453);
  float t=.35+.12*jit;
  if(ro.y>2.){if(rd.y>=0.)t=99.;else t=max(t,(2.-ro.y)/rd.y+.05*jit);}
  for(int i=0;i<66;i++){
    if(sum.a>.98||t>30.)break;
    vec3 p=ro+t*rd;
    if(p.y>2.4&&rd.y>0.)break;
    float d=t<7.?map5(p):map3(p);
    d-=part*smoothstep(12.,2.,t);
    if(d>.01){
      float dif=clamp((d-map3(p+.42*sun))/.5,0.,1.);
      vec3 c=mix(lit,sha,clamp(d*.95,0.,1.));
      c=mix(c,lit,dif*.65);
      c=mix(c,hor,1.-exp(-.00032*t*t*t));
      float a=min(1.,d*.42*max(1.,t*.12));
      sum+=vec4(c*a,a)*(1.-sum.a);
    }
    t+=max(.08,.036*t);
  }
  vec3 col=sky*(1.-sum.a)+sum.rgb;
  gl_FragColor=vec4(col+(jit-.5)/255.,1.);
}`;
const sh = (t, s) => { const o = gl.createShader(t); gl.shaderSource(o, s); gl.compileShader(o); return o; };
const pr = gl.createProgram();
gl.attachShader(pr, sh(gl.VERTEX_SHADER, VS)); gl.attachShader(pr, sh(gl.FRAGMENT_SHADER, FS));
gl.linkProgram(pr);
if (!gl.getProgramParameter(pr, gl.LINK_STATUS)) { console.warn('Sky shader unavailable', gl.getProgramInfoLog(pr)); return; }
gl.useProgram(pr);
gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
gl.enableVertexAttribArray(0); gl.bindAttribLocation(pr, 0, 'p');
gl.vertexAttribPointer(gl.getAttribLocation(pr, 'p'), 2, gl.FLOAT, false, 0, 0);

// noise: red holds the green channel of the next slice, so one lookup blends two slices
const G = new Uint8Array(65536), px = new Uint8Array(65536 * 4);
let seed = 9; const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
for (let i = 0; i < 65536; i++) G[i] = rnd() * 256;
for (let y = 0; y < 256; y++) for (let x = 0; x < 256; x++) {
  const i = y * 256 + x;
  px[i * 4 + 1] = G[i]; px[i * 4] = G[((y + 239) & 255) * 256 + ((x + 37) & 255)]; px[i * 4 + 3] = 255;
}
gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 256, 256, 0, gl.RGBA, gl.UNSIGNED_BYTE, px);
gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);

const U = {}; for (const n of ['R', 'T', 'N', 'H', 'Z', 'K', 'M']) U[n] = gl.getUniformLocation(pr, n);
let q = innerWidth < 820 ? .42 : .5, time = 20, last = 0, slow = 0, dirty = true, lost = false;
const m = { x: 0, y: -2, tx: 0, ty: -2, k: 0, tk: 0 };
const size = () => {
  const w = Math.max(2, Math.round(Math.min(innerWidth, 1700) * q)), h = Math.round(w * innerHeight / innerWidth);
  if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; } gl.viewport(0, 0, w, h); dirty = true;
};
let rw = innerWidth, rh = innerHeight;
addEventListener('resize', () => { // a phone's address bar sliding away is not worth a redraw
  if (innerWidth === rw && Math.abs(innerHeight - rh) < 130) return;
  rw = innerWidth; rh = innerHeight; size();
}); size();
addEventListener('pointermove', e => {
  if (e.pointerType === 'touch') return;
  m.tx = (2 * e.clientX - innerWidth) / innerHeight; m.ty = 1 - 2 * e.clientY / innerHeight; m.tk = 1;
}, { passive: true });
document.documentElement.addEventListener('pointerleave', () => m.tk = 0);
cv.addEventListener('webglcontextlost', () => { lost = true; });
S.ok = true;
S.redraw = () => dirty = true;

const frame = now => {
  requestAnimationFrame(frame);
  if (lost || document.hidden || !S.active) { last = now; return; }
  const dt = now - last; if (dt < 30) return;
  last = now;
  if (S.still && !dirty) return;
  // drop resolution on slower machines
  if (dt > 52 && dt < 400) { if (++slow > 14 && q > .2) { q *= .8; slow = 0; size(); } } else slow = Math.max(0, slow - 1);
  if (!S.still) time += Math.min(dt, 80) / 1000;
  m.x += (m.tx - m.x) * .09; m.y += (m.ty - m.y) * .09; m.k += ((S.still ? 0 : m.tk) - m.k) * .06;
  gl.uniform2f(U.R, cv.width, cv.height); gl.uniform1f(U.T, time); gl.uniform1f(U.N, S.night);
  gl.uniform1f(U.H, S.height); gl.uniform1f(U.Z, S.travel); gl.uniform1f(U.K, m.k * .75); gl.uniform2f(U.M, m.x, m.y);
  gl.drawArrays(gl.TRIANGLES, 0, 3); dirty = false;
};
requestAnimationFrame(frame);
})();
