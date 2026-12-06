import { withExif } from '@/lib/exif'
import { outputSize, sourceTransform, type Affine, type AdjustKey, type PhotoEdits, type Size } from '@/lib/photoEdits'
import {
  BLEND_MODES,
  findFilter,
  MAX_FILTER_OPS,
  opMatrix,
  type ColorMatrix,
  type FilterOverlay,
} from '@/lib/photoFilters'

export interface RenderOptions {
  width: number
  height: number
  full?: boolean
  plain?: boolean
}

export interface PhotoRenderer {
  kind: 'webgl' | 'canvas'
  canvas: HTMLCanvasElement
  maxSize: number
  draw: (edits: PhotoEdits, options: RenderOptions) => void
  dispose: () => void
}

export type PhotoSource = HTMLCanvasElement

interface Params {
  geo: Affine
  step: [number, number]
  out: [number, number]
  ops: ColorMatrix[]
  overlay: FilterOverlay | null
  strength: number
  adjust: Record<AdjustKey, number>
  grainScale: number
  plain: boolean
}

const VERTEX = `
attribute vec2 a_pos;
varying vec2 v_uv;
void main() {
  v_uv = vec2(a_pos.x * 0.5 + 0.5, 0.5 - a_pos.y * 0.5);
  gl_Position = vec4(a_pos, 0.0, 1.0);
}
`

const FRAGMENT = `
#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif
varying vec2 v_uv;
uniform sampler2D u_image;
uniform vec3 u_geo0;
uniform vec3 u_geo1;
uniform vec2 u_step;
uniform vec2 u_out;
uniform float u_plain;
uniform mat4 u_ops[${MAX_FILTER_OPS}];
uniform int u_opCount;
uniform int u_ovShape;
uniform vec4 u_ov0;
uniform vec4 u_ov1;
uniform vec2 u_ovStops;
uniform int u_blend;
uniform float u_strength;
uniform vec4 u_adj1;
uniform vec4 u_adj2;
uniform vec4 u_adj3;

const vec3 LUMA = vec3(0.2126, 0.7152, 0.0722);

vec3 blendColor(vec3 b, vec3 s) {
  if (u_blend == 0) return b * s;
  if (u_blend == 1) {
    vec3 lo = 2.0 * b * s;
    vec3 hi = 1.0 - 2.0 * (1.0 - b) * (1.0 - s);
    return mix(lo, hi, step(0.5, b));
  }
  if (u_blend == 2) return max(b, s);
  if (u_blend == 3) return min(b, s);
  if (u_blend == 4) {
    vec3 d = mix(((16.0 * b - 12.0) * b + 4.0) * b, sqrt(b), step(0.25, b));
    vec3 lo = b - (1.0 - 2.0 * s) * b * (1.0 - b);
    vec3 hi = b + (2.0 * s - 1.0) * (d - b);
    return mix(lo, hi, step(0.5, s));
  }
  return b + s - b * s;
}

vec3 overlay(vec3 c) {
  if (u_ovShape == 0) return c;
  float t = 0.0;
  if (u_ovShape == 2) {
    t = length((v_uv - 0.5) * u_out) / (0.5 * length(u_out));
  } else if (u_ovShape == 3) {
    t = v_uv.y;
  }
  float span = max(u_ovStops.y - u_ovStops.x, 0.0001);
  t = clamp((t - u_ovStops.x) / span, 0.0, 1.0);
  float a = mix(u_ov0.a, u_ov1.a, t);
  vec3 pm = mix(u_ov0.rgb * u_ov0.a, u_ov1.rgb * u_ov1.a, t);
  vec3 s = a > 0.0001 ? pm / a : vec3(0.0);
  return (1.0 - a) * c + a * blendColor(c, s);
}

float noise(vec2 p) {
  return fract(sin(mod(dot(p, vec2(12.9898, 78.233)), 6.2831853)) * 43758.5453);
}

vec2 source(vec2 uv) {
  vec3 p = vec3(uv, 1.0);
  return vec2(dot(u_geo0, p), dot(u_geo1, p));
}

void main() {
  vec2 src = source(v_uv);
  vec3 c = texture2D(u_image, src).rgb;
  if (u_plain > 0.5) {
    gl_FragColor = vec4(c, 1.0);
    return;
  }

  float sharpen = u_adj3.y;
  if (sharpen > 0.0) {
    vec3 around = texture2D(u_image, src + vec2(u_step.x, 0.0)).rgb
      + texture2D(u_image, src - vec2(u_step.x, 0.0)).rgb
      + texture2D(u_image, src + vec2(0.0, u_step.y)).rgb
      + texture2D(u_image, src - vec2(0.0, u_step.y)).rgb;
    c = clamp(c + (c - around * 0.25) * sharpen * 1.5, 0.0, 1.0);
  }

  if (u_opCount > 0 || u_ovShape > 0) {
    vec3 f = overlay(c);
    for (int i = 0; i < ${MAX_FILTER_OPS}; i++) {
      if (i >= u_opCount) break;
      f = clamp((u_ops[i] * vec4(f, 1.0)).rgb, 0.0, 1.0);
    }
    c = mix(c, f, u_strength);
  }

  float brightness = u_adj1.x;
  float contrast = u_adj1.y;
  float saturation = u_adj1.z;
  float warmth = u_adj1.w;
  float tint = u_adj2.x;
  float highlights = u_adj2.y;
  float shadows = u_adj2.z;
  float fade = u_adj2.w;
  float vignette = u_adj3.x;
  float grain = u_adj3.z;

  c = pow(max(c, vec3(0.0)), vec3(pow(2.0, -brightness * 0.8)));
  c = clamp((c - 0.5) * (contrast > 0.0 ? 1.0 + contrast : 1.0 + contrast * 0.7) + 0.5, 0.0, 1.0);
  float l = dot(c, LUMA);
  c = clamp(c + highlights * 0.25 * smoothstep(0.5, 1.0, l) + shadows * 0.25 * (1.0 - smoothstep(0.0, 0.5, l)), 0.0, 1.0);
  l = dot(c, LUMA);
  c = clamp(mix(vec3(l), c, 1.0 + saturation), 0.0, 1.0);
  c = clamp(c * vec3(1.0 + 0.1 * warmth + 0.03 * tint, 1.0 - 0.06 * tint, 1.0 - 0.1 * warmth + 0.03 * tint), 0.0, 1.0);
  c = c * (1.0 - 0.22 * fade) + 0.12 * fade;

  if (vignette > 0.0) {
    float ar = u_out.x / u_out.y;
    float d = length((v_uv - 0.5) * vec2(ar, 1.0)) / length(vec2(ar, 1.0) * 0.5);
    c *= 1.0 - vignette * 0.75 * smoothstep(0.3, 1.0, d);
  }
  if (grain > 0.0) {
    c += (noise(floor(v_uv * u_out / u_adj3.w)) - 0.5) * grain * 0.16;
  }

  gl_FragColor = vec4(clamp(c, 0.0, 1.0), 1.0);
}
`

const SHAPES = { solid: 1, radial: 2, linear: 3 } as const
const CANVAS_MAX = 3072
export const EXPORT_MAX = 4096
const JPEG_QUALITY = [0.92, 0.86, 0.8]

function params(edits: PhotoEdits, source: Size, options: RenderOptions): Params {
  const geo = sourceTransform(edits, source, options.full)
  const filter = findFilter(edits.filter)
  const long = Math.max(options.width, options.height)
  return {
    geo,
    step: [
      Math.max(1 / source.width, Math.hypot(geo[0], geo[3]) / options.width),
      Math.max(1 / source.height, Math.hypot(geo[1], geo[4]) / options.height),
    ],
    out: [options.width, options.height],
    ops: filter ? filter.ops.slice(0, MAX_FILTER_OPS).map(opMatrix) : [],
    overlay: filter?.overlay ?? null,
    strength: edits.strength / 100,
    adjust: edits.adjust,
    grainScale: Math.max(1, long / 1600),
    plain: !!options.plain,
  }
}

function adjustVectors(adjust: Record<AdjustKey, number>): [number[], number[], number[]] {
  const a = (key: AdjustKey) => adjust[key] / 100
  return [
    [a('brightness'), a('contrast'), a('saturation'), a('warmth')],
    [a('tint'), a('highlights'), a('shadows'), a('fade')],
    [a('vignette'), a('sharpen'), a('grain'), 1],
  ]
}

function createWebGl(canvas: HTMLCanvasElement, source: PhotoSource, keep: boolean): PhotoRenderer | null {
  const gl = canvas.getContext('webgl', {
    alpha: false,
    antialias: false,
    depth: false,
    stencil: false,
    premultipliedAlpha: false,
    preserveDrawingBuffer: keep,
  }) as WebGLRenderingContext | null
  if (!gl) {
    return null
  }

  const compile = (type: number, text: string) => {
    const shader = gl.createShader(type)
    if (!shader) {
      return null
    }
    gl.shaderSource(shader, text)
    gl.compileShader(shader)
    return gl.getShaderParameter(shader, gl.COMPILE_STATUS) ? shader : null
  }
  const vertex = compile(gl.VERTEX_SHADER, VERTEX)
  const fragment = compile(gl.FRAGMENT_SHADER, FRAGMENT)
  const program = gl.createProgram()
  if (!vertex || !fragment || !program) {
    return null
  }
  gl.attachShader(program, vertex)
  gl.attachShader(program, fragment)
  gl.linkProgram(program)
  if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
    return null
  }
  gl.useProgram(program)

  const buffer = gl.createBuffer()
  gl.bindBuffer(gl.ARRAY_BUFFER, buffer)
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]), gl.STATIC_DRAW)
  const position = gl.getAttribLocation(program, 'a_pos')
  gl.enableVertexAttribArray(position)
  gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0)

  const texture = gl.createTexture()
  gl.bindTexture(gl.TEXTURE_2D, texture)
  gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false)
  gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false)
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE)
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE)
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR)
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR)
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source)
  if (gl.getError() !== gl.NO_ERROR) {
    return null
  }

  const at = (name: string) => gl.getUniformLocation(program, name)
  const uniforms = {
    geo0: at('u_geo0'),
    geo1: at('u_geo1'),
    step: at('u_step'),
    out: at('u_out'),
    plain: at('u_plain'),
    ops: at('u_ops'),
    opCount: at('u_opCount'),
    ovShape: at('u_ovShape'),
    ov0: at('u_ov0'),
    ov1: at('u_ov1'),
    ovStops: at('u_ovStops'),
    blend: at('u_blend'),
    strength: at('u_strength'),
    adj1: at('u_adj1'),
    adj2: at('u_adj2'),
    adj3: at('u_adj3'),
  }
  const size = { width: source.width, height: source.height }
  const viewport = gl.getParameter(gl.MAX_VIEWPORT_DIMS) as Int32Array
  const maxSize = Math.min(
    gl.getParameter(gl.MAX_TEXTURE_SIZE) as number,
    gl.getParameter(gl.MAX_RENDERBUFFER_SIZE) as number,
    viewport[0],
    viewport[1],
  )

  return {
    kind: 'webgl',
    canvas,
    maxSize,
    draw(edits, options) {
      if (canvas.width !== options.width || canvas.height !== options.height) {
        canvas.width = options.width
        canvas.height = options.height
      }
      const p = params(edits, size, { ...options, width: gl.drawingBufferWidth, height: gl.drawingBufferHeight })
      gl.viewport(0, 0, gl.drawingBufferWidth, gl.drawingBufferHeight)
      gl.uniform3f(uniforms.geo0, p.geo[0], p.geo[1], p.geo[2])
      gl.uniform3f(uniforms.geo1, p.geo[3], p.geo[4], p.geo[5])
      gl.uniform2f(uniforms.step, p.step[0], p.step[1])
      gl.uniform2f(uniforms.out, p.out[0], p.out[1])
      gl.uniform1f(uniforms.plain, p.plain ? 1 : 0)
      const ops = new Float32Array(MAX_FILTER_OPS * 16)
      p.ops.forEach((m, index) => {
        ops.set([m[0], m[4], m[8], 0, m[1], m[5], m[9], 0, m[2], m[6], m[10], 0, m[3], m[7], m[11], 1], index * 16)
      })
      gl.uniformMatrix4fv(uniforms.ops, false, ops)
      gl.uniform1i(uniforms.opCount, p.ops.length)
      const overlay = p.overlay
      gl.uniform1i(uniforms.ovShape, overlay ? SHAPES[overlay.shape] : 0)
      if (overlay) {
        gl.uniform4f(uniforms.ov0, overlay.from[0] / 255, overlay.from[1] / 255, overlay.from[2] / 255, overlay.from[3])
        gl.uniform4f(uniforms.ov1, overlay.to[0] / 255, overlay.to[1] / 255, overlay.to[2] / 255, overlay.to[3])
        gl.uniform2f(uniforms.ovStops, overlay.stops[0], overlay.stops[1])
        gl.uniform1i(uniforms.blend, BLEND_MODES.indexOf(overlay.blend))
      }
      gl.uniform1f(uniforms.strength, p.strength)
      const [adj1, adj2, adj3] = adjustVectors(p.adjust)
      gl.uniform4fv(uniforms.adj1, adj1)
      gl.uniform4fv(uniforms.adj2, adj2)
      gl.uniform4fv(uniforms.adj3, [adj3[0], adj3[1], adj3[2], p.grainScale])
      gl.drawArrays(gl.TRIANGLES, 0, 6)
    },
    dispose() {
      gl.deleteTexture(texture)
      gl.deleteBuffer(buffer)
      gl.deleteProgram(program)
      gl.getExtension('WEBGL_lose_context')?.loseContext()
    },
  }
}

const LR = 0.2126
const LG = 0.7152
const LB = 0.0722

function clamp01(value: number): number {
  return value < 0 ? 0 : value > 1 ? 1 : value
}

function smooth(edge0: number, edge1: number, x: number): number {
  const t = clamp01((x - edge0) / (edge1 - edge0))
  return t * t * (3 - 2 * t)
}

function blendChannel(mode: number, b: number, s: number): number {
  if (mode === 0) return b * s
  if (mode === 1) return b < 0.5 ? 2 * b * s : 1 - 2 * (1 - b) * (1 - s)
  if (mode === 2) return Math.max(b, s)
  if (mode === 3) return Math.min(b, s)
  if (mode === 4) {
    if (s < 0.5) {
      return b - (1 - 2 * s) * b * (1 - b)
    }
    const d = b < 0.25 ? ((16 * b - 12) * b + 4) * b : Math.sqrt(b)
    return b + (2 * s - 1) * (d - b)
  }
  return b + s - b * s
}

function noise(x: number, y: number): number {
  const v = Math.sin((x * 12.9898 + y * 78.233) % (Math.PI * 2)) * 43758.5453
  return v - Math.floor(v)
}

function createCanvas2d(canvas: HTMLCanvasElement, source: PhotoSource): PhotoRenderer | null {
  const sctx = source.getContext('2d', { willReadFrequently: true })
  const ctx = canvas.getContext('2d')
  if (!sctx || !ctx) {
    return null
  }
  const sw = source.width
  const sh = source.height
  const pixels = sctx.getImageData(0, 0, sw, sh).data

  const fetch = (u: number, v: number, out: number[]) => {
    const x = Math.min(sw - 1, Math.max(0, u * sw - 0.5))
    const y = Math.min(sh - 1, Math.max(0, v * sh - 0.5))
    const x0 = Math.floor(x)
    const y0 = Math.floor(y)
    const x1 = Math.min(sw - 1, x0 + 1)
    const y1 = Math.min(sh - 1, y0 + 1)
    const fx = x - x0
    const fy = y - y0
    for (let c = 0; c < 3; c++) {
      const a = pixels[(y0 * sw + x0) * 4 + c]
      const b = pixels[(y0 * sw + x1) * 4 + c]
      const d = pixels[(y1 * sw + x0) * 4 + c]
      const e = pixels[(y1 * sw + x1) * 4 + c]
      out[c] = ((a + (b - a) * fx) * (1 - fy) + (d + (e - d) * fx) * fy) / 255
    }
  }

  return {
    kind: 'canvas',
    canvas,
    maxSize: CANVAS_MAX,
    draw(edits, options) {
      const width = options.width
      const height = options.height
      if (canvas.width !== width || canvas.height !== height) {
        canvas.width = width
        canvas.height = height
      }
      const p = params(edits, { width: sw, height: sh }, options)
      const [adj1, adj2, adj3] = adjustVectors(p.adjust)
      const [brightness, contrast, saturation, warmth] = adj1
      const [tint, highlights, shadows, fade] = adj2
      const [vignette, sharpen, grain] = adj3
      const gamma = Math.pow(2, -brightness * 0.8)
      const contrastFactor = contrast > 0 ? 1 + contrast : 1 + contrast * 0.7
      const overlay = p.overlay
      const mode = overlay ? BLEND_MODES.indexOf(overlay.blend) : 0
      const half = 0.5 * Math.hypot(width, height)
      const ar = width / height
      const vignetteNorm = Math.hypot(ar, 1) * 0.5
      const g = p.geo
      const image = ctx.createImageData(width, height)
      const data = image.data
      const c = [0, 0, 0]
      const n = [0, 0, 0]
      const f = [0, 0, 0]
      const wr = 1 + 0.1 * warmth + 0.03 * tint
      const wg = 1 - 0.06 * tint
      const wb = 1 - 0.1 * warmth + 0.03 * tint

      for (let y = 0; y < height; y++) {
        const v = (y + 0.5) / height
        for (let x = 0; x < width; x++) {
          const u = (x + 0.5) / width
          const su = g[0] * u + g[1] * v + g[2]
          const sv = g[3] * u + g[4] * v + g[5]
          fetch(su, sv, c)
          const index = (y * width + x) * 4
          if (p.plain) {
            data[index] = c[0] * 255
            data[index + 1] = c[1] * 255
            data[index + 2] = c[2] * 255
            data[index + 3] = 255
            continue
          }
          if (sharpen > 0) {
            const sum = [0, 0, 0]
            for (const [dx, dy] of [
              [p.step[0], 0],
              [-p.step[0], 0],
              [0, p.step[1]],
              [0, -p.step[1]],
            ]) {
              fetch(su + dx, sv + dy, n)
              sum[0] += n[0]
              sum[1] += n[1]
              sum[2] += n[2]
            }
            for (let k = 0; k < 3; k++) {
              c[k] = clamp01(c[k] + (c[k] - sum[k] * 0.25) * sharpen * 1.5)
            }
          }
          if (p.ops.length || overlay) {
            f[0] = c[0]
            f[1] = c[1]
            f[2] = c[2]
            if (overlay) {
              let t = 0
              if (overlay.shape === 'radial') {
                t = Math.hypot((u - 0.5) * width, (v - 0.5) * height) / half
              } else if (overlay.shape === 'linear') {
                t = v
              }
              t = clamp01((t - overlay.stops[0]) / Math.max(overlay.stops[1] - overlay.stops[0], 0.0001))
              const a = overlay.from[3] + (overlay.to[3] - overlay.from[3]) * t
              for (let k = 0; k < 3; k++) {
                const pm =
                  (overlay.from[k] / 255) * overlay.from[3] * (1 - t) + (overlay.to[k] / 255) * overlay.to[3] * t
                const s = a > 0.0001 ? pm / a : 0
                f[k] = (1 - a) * f[k] + a * blendChannel(mode, f[k], s)
              }
            }
            for (const m of p.ops) {
              const r = clamp01(m[0] * f[0] + m[1] * f[1] + m[2] * f[2] + m[3])
              const gg = clamp01(m[4] * f[0] + m[5] * f[1] + m[6] * f[2] + m[7])
              const b = clamp01(m[8] * f[0] + m[9] * f[1] + m[10] * f[2] + m[11])
              f[0] = r
              f[1] = gg
              f[2] = b
            }
            for (let k = 0; k < 3; k++) {
              c[k] = c[k] + (f[k] - c[k]) * p.strength
            }
          }
          for (let k = 0; k < 3; k++) {
            c[k] = clamp01((Math.pow(Math.max(c[k], 0), gamma) - 0.5) * contrastFactor + 0.5)
          }
          let l = c[0] * LR + c[1] * LG + c[2] * LB
          const lift = highlights * 0.25 * smooth(0.5, 1, l) + shadows * 0.25 * (1 - smooth(0, 0.5, l))
          for (let k = 0; k < 3; k++) {
            c[k] = clamp01(c[k] + lift)
          }
          l = c[0] * LR + c[1] * LG + c[2] * LB
          for (let k = 0; k < 3; k++) {
            c[k] = clamp01(l + (c[k] - l) * (1 + saturation))
          }
          c[0] = clamp01(c[0] * wr)
          c[1] = clamp01(c[1] * wg)
          c[2] = clamp01(c[2] * wb)
          let shade = 1
          if (vignette > 0) {
            const d = Math.hypot((u - 0.5) * ar, v - 0.5) / vignetteNorm
            shade = 1 - vignette * 0.75 * smooth(0.3, 1, d)
          }
          const speck =
            grain > 0
              ? (noise(Math.floor((u * width) / p.grainScale), Math.floor((v * height) / p.grainScale)) - 0.5) *
                grain *
                0.16
              : 0
          for (let k = 0; k < 3; k++) {
            data[index + k] = clamp01((c[k] * (1 - 0.22 * fade) + 0.12 * fade) * shade + speck) * 255
          }
          data[index + 3] = 255
        }
      }
      ctx.putImageData(image, 0, 0)
    },
    dispose() {
      canvas.width = 0
      canvas.height = 0
    },
  }
}

export function createRenderer(canvas: HTMLCanvasElement, source: PhotoSource, keep = false): PhotoRenderer | null {
  return createWebGl(canvas, source, keep) ?? createCanvas2d(canvas, source)
}

export function webglMaxSize(): number {
  const canvas = document.createElement('canvas')
  const gl = canvas.getContext('webgl') as WebGLRenderingContext | null
  if (!gl) {
    return 0
  }
  const size = gl.getParameter(gl.MAX_TEXTURE_SIZE) as number
  gl.getExtension('WEBGL_lose_context')?.loseContext()
  return size
}

export async function loadImage(url: string): Promise<HTMLImageElement> {
  const image = new Image()
  image.decoding = 'async'
  image.src = url
  await image.decode()
  if (!image.naturalWidth || !image.naturalHeight) {
    throw new Error('This photo could not be opened.')
  }
  return image
}

export function scaledSource(
  image: CanvasImageSource & { width: number; height: number },
  maxSide: number,
): PhotoSource {
  const width = image instanceof HTMLImageElement ? image.naturalWidth : image.width
  const height = image instanceof HTMLImageElement ? image.naturalHeight : image.height
  const scale = Math.min(1, maxSide / Math.max(width, height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(width * scale))
  canvas.height = Math.max(1, Math.round(height * scale))
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (ctx) {
    ctx.imageSmoothingEnabled = true
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(image, 0, 0, canvas.width, canvas.height)
  }
  return canvas
}

function toBlob(canvas: HTMLCanvasElement, type: string, quality: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('This photo could not be saved.'))), type, quality)
  })
}

function outputType(file: File, allowed: string[]): string {
  if (allowed.includes('image/jpeg') || !['image/png', 'image/webp'].includes(file.type)) {
    return 'image/jpeg'
  }
  return file.type
}

function renamed(name: string, type: string): string {
  const base = name.replace(/\.[^./]+$/, '') || 'photo'
  return `${base}.${type === 'image/jpeg' ? 'jpg' : type.split('/')[1]}`
}

export class PhotoTooLargeError extends Error {}

export async function exportPhoto(
  file: File,
  url: string,
  edits: PhotoEdits,
  rules: { maxBytes: number; allowedTypes: string[] },
  exif: Uint8Array | null,
): Promise<File> {
  const image = await loadImage(url)
  const limit = Math.min(EXPORT_MAX, webglMaxSize() || CANVAS_MAX)
  const source = scaledSource(image, limit)
  const canvas = document.createElement('canvas')
  const renderer = createRenderer(canvas, source, true)
  if (!renderer) {
    throw new Error('This browser can’t save edited photos.')
  }
  const type = outputType(file, rules.allowedTypes)
  try {
    let size = outputSize(edits, source, renderer.maxSize)
    for (let attempt = 0; attempt < 8; attempt++) {
      for (const quality of type === 'image/jpeg' ? JPEG_QUALITY : [1]) {
        renderer.draw(edits, size)
        let blob = await toBlob(canvas, type, quality)
        if (type === 'image/jpeg' && exif) {
          blob = await withExif(blob, exif)
        }
        if (blob.size <= rules.maxBytes) {
          return new File([blob], renamed(file.name, type), { type, lastModified: Date.now() })
        }
      }
      size = { width: Math.max(1, Math.round(size.width * 0.85)), height: Math.max(1, Math.round(size.height * 0.85)) }
    }
    throw new PhotoTooLargeError('This photo is still too big after editing.')
  } finally {
    renderer.dispose()
    source.width = 0
    source.height = 0
  }
}
