#!/usr/bin/env node
/**
 * Generador local sin dependencias externas de iconos PNG estáticos para la PWA
 * independiente «Merengue Admin» (`/merengue`), visualmente diferenciados de los
 * iconos de jugadores: gorro Merengue sobre escudo administrativo sobrio (#0f172a
 * + borde índigo #4f46e5 + detalle dorado #fbbf24), más `badge-96.png` monocromo
 * blanco sobre transparente para notificaciones Push en Android/SO.
 *
 * Uso: node html/smw_core/scripts/generate_admin_pwa_icons.mjs
 */

import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const htmlDir = path.resolve(__dirname, '..', '..');
const svgPath = path.join(htmlDir, 'assets', 'images', 'merengue-cap.svg');
const outDir = path.join(htmlDir, 'assets', 'icons', 'admin');

fs.mkdirSync(outDir, { recursive: true });

const svgSource = fs.readFileSync(svgPath, 'utf8');
const rectRegex = /<rect\s+([^>]+?)\/>/g;
const attrRegex = /([a-zA-Z-]+)="([^"]*)"/g;

function parseHexColor(hex) {
    const clean = hex.replace('#', '').trim();
    if (clean.length === 3) {
        return [
            parseInt(clean[0] + clean[0], 16),
            parseInt(clean[1] + clean[1], 16),
            parseInt(clean[2] + clean[2], 16),
        ];
    }
    return [
        parseInt(clean.slice(0, 2), 16),
        parseInt(clean.slice(2, 4), 16),
        parseInt(clean.slice(4, 6), 16),
    ];
}

const capRects = [];
let match;
while ((match = rectRegex.exec(svgSource)) !== null) {
    const attrs = {};
    let attrMatch;
    while ((attrMatch = attrRegex.exec(match[1])) !== null) {
        attrs[attrMatch[1]] = attrMatch[2];
    }
    if (attrs.x !== undefined && attrs.y !== undefined && attrs.width !== undefined && attrs.height !== undefined && attrs.fill) {
        const [r, g, b] = parseHexColor(attrs.fill);
        const opacity = attrs.opacity !== undefined ? Math.max(0, Math.min(1, parseFloat(attrs.opacity))) : 1;
        capRects.push({
            x: parseInt(attrs.x, 10),
            y: parseInt(attrs.y, 10),
            w: parseInt(attrs.width, 10),
            h: parseInt(attrs.height, 10),
            r,
            g,
            b,
            a: opacity,
        });
    }
}

if (capRects.length === 0) {
    throw new Error('No se encontraron elementos <rect> en merengue-cap.svg');
}

function blendPixel(rgba, size, px, py, r, g, b, srcA, opaqueOnly) {
    if (px < 0 || py < 0 || px >= size || py >= size || srcA <= 0) {
        return;
    }
    const idx = (py * size + px) * 4;
    const dstA = rgba[idx + 3] / 255;
    const outA = srcA + dstA * (1 - srcA);
    if (outA <= 0) {
        rgba[idx] = 0;
        rgba[idx + 1] = 0;
        rgba[idx + 2] = 0;
        rgba[idx + 3] = 0;
        return;
    }
    rgba[idx] = Math.round((r * srcA + rgba[idx] * dstA * (1 - srcA)) / outA);
    rgba[idx + 1] = Math.round((g * srcA + rgba[idx + 1] * dstA * (1 - srcA)) / outA);
    rgba[idx + 2] = Math.round((b * srcA + rgba[idx + 2] * dstA * (1 - srcA)) / outA);
    rgba[idx + 3] = opaqueOnly ? 255 : Math.round(outA * 255);
}

function fillRect(rgba, size, x, y, w, h, hex, alpha, opaqueOnly) {
    const [r, g, b] = parseHexColor(hex);
    const x0 = Math.max(0, Math.floor(x));
    const y0 = Math.max(0, Math.floor(y));
    const x1 = Math.min(size, Math.ceil(x + w));
    const y1 = Math.min(size, Math.ceil(y + h));
    for (let py = y0; py < y1; py++) {
        for (let px = x0; px < x1; px++) {
            blendPixel(rgba, size, px, py, r, g, b, alpha, opaqueOnly);
        }
    }
}

// Punto dentro de un escudo heráldico geométrico normalizado [0..1]
function isInsideShield(nx, ny) {
    if (ny < 0.08 || ny > 0.92) {
        return false;
    }
    const dx = Math.abs(nx - 0.5);
    if (ny <= 0.54) {
        return dx <= 0.39;
    }
    // Curva inferior hacia la punta (0.5, 0.92)
    const t = (ny - 0.54) / (0.92 - 0.54);
    const halfWidth = 0.39 * (1 - t * t);
    return dx <= halfWidth;
}

function renderAdminShieldIcon({ size, capScale, bgHex, includeAlpha, safeMargin }) {
    const rgba = Buffer.alloc(size * size * 4, 0);
    const opaqueOnly = !includeAlpha;

    // 1. Fondo sobrio azul pizarra oscuro (#0f172a)
    if (bgHex) {
        fillRect(rgba, size, 0, 0, size, size, bgHex, 1, opaqueOnly);
    }

    // 2. Dibujar escudo administrativo centrado (borde índigo + interior pizarra + filete dorado)
    const margin = safeMargin ? Math.round(size * 0.14) : Math.round(size * 0.04);
    const boxSize = size - margin * 2;

    const [outerR, outerG, outerB] = parseHexColor('#4f46e5');
    const [innerR, innerG, innerB] = parseHexColor('#1e293b');
    const [goldR, goldG, goldB] = parseHexColor('#fbbf24');

    for (let py = margin; py < size - margin; py++) {
        const ny = (py - margin) / boxSize;
        for (let px = margin; px < size - margin; px++) {
            const nx = (px - margin) / boxSize;
            if (!isInsideShield(nx, ny)) {
                continue;
            }
            // Escala interior para distinguir borde exterior e interior
            const inInner = isInsideShield(0.5 + (nx - 0.5) * 1.12, 0.5 + (ny - 0.5) * 1.12);
            const inCore = isInsideShield(0.5 + (nx - 0.5) * 1.19, 0.5 + (ny - 0.5) * 1.19);

            if (inCore) {
                blendPixel(rgba, size, px, py, innerR, innerG, innerB, 1, opaqueOnly);
            } else if (inInner) {
                blendPixel(rgba, size, px, py, goldR, goldG, goldB, 1, opaqueOnly);
            } else {
                blendPixel(rgba, size, px, py, outerR, outerG, outerB, 1, opaqueOnly);
            }
        }
    }

    // 3. Gorro Merengue centrado en la parte superior/central del escudo
    const drawnSize = 64 * capScale;
    const offsetX = Math.floor((size - drawnSize) / 2);
    const offsetY = Math.floor((size - drawnSize) / 2) - Math.round(size * 0.03);

    for (const rect of capRects) {
        const startX = offsetX + rect.x * capScale;
        const startY = offsetY + rect.y * capScale;
        const endX = Math.min(size, startX + rect.w * capScale);
        const endY = Math.min(size, startY + rect.h * capScale);
        for (let py = Math.max(0, startY); py < endY; py++) {
            for (let px = Math.max(0, startX); px < endX; px++) {
                blendPixel(rgba, size, px, py, rect.r, rect.g, rect.b, rect.a, opaqueOnly);
            }
        }
    }

    // 4. Barra inferior administrativa dorada (diferenciador visual claro respecto a la app de jugadores)
    const barW = Math.round(size * (safeMargin ? 0.24 : 0.30));
    const barH = Math.max(4, Math.round(size * 0.035));
    const barX = Math.floor((size - barW) / 2);
    const barY = Math.floor(size * (safeMargin ? 0.69 : 0.72));
    fillRect(rgba, size, barX, barY, barW, barH, '#fbbf24', 0.95, opaqueOnly);

    return rgba;
}

// Badge monocromo (silueta blanca de escudo + gorro sobre transparente) para barra de estado Android/OS
function renderNotificationBadge(size) {
    const rgba = Buffer.alloc(size * size * 4, 0);
    const margin = Math.round(size * 0.08);
    const boxSize = size - margin * 2;

    // Silueta blanca del escudo con hueco interior y forma del gorro en blanco
    for (let py = margin; py < size - margin; py++) {
        const ny = (py - margin) / boxSize;
        for (let px = margin; px < size - margin; px++) {
            const nx = (px - margin) / boxSize;
            if (!isInsideShield(nx, ny)) {
                continue;
            }
            const inHollow = isInsideShield(0.5 + (nx - 0.5) * 1.24, 0.5 + (ny - 0.5) * 1.24);
            if (!inHollow) {
                blendPixel(rgba, size, px, py, 255, 255, 255, 1, false);
            }
        }
    }

    // Silueta simplificada del gorro en blanco puro en el centro
    const capScale = 1;
    const drawnSize = 64 * capScale;
    const offsetX = Math.floor((size - drawnSize) / 2);
    const offsetY = Math.floor((size - drawnSize) / 2) - 2;
    for (const rect of capRects) {
        // Ignorar la sombra inferior semitransparente para mantener la silueta limpia
        if (rect.a < 0.8) {
            continue;
        }
        const startX = offsetX + rect.x * capScale;
        const startY = offsetY + rect.y * capScale;
        const endX = Math.min(size, startX + rect.w * capScale);
        const endY = Math.min(size, startY + rect.h * capScale);
        for (let py = Math.max(0, startY); py < endY; py++) {
            for (let px = Math.max(0, startX); px < endX; px++) {
                blendPixel(rgba, size, px, py, 255, 255, 255, 1, false);
            }
        }
    }

    return rgba;
}

// Codificador PNG estándar (RFC 2083)
const crcTable = new Uint32Array(256);
for (let n = 0; n < 256; n++) {
    let c = n;
    for (let k = 0; k < 8; k++) {
        c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
    }
    crcTable[n] = c >>> 0;
}

function crc32(buf) {
    let c = 0xffffffff;
    for (let i = 0; i < buf.length; i++) {
        c = crcTable[(c ^ buf[i]) & 0xff] ^ (c >>> 8);
    }
    return (c ^ 0xffffffff) >>> 0;
}

function makeChunk(type, data) {
    const typeBuf = Buffer.from(type, 'ascii');
    const lenBuf = Buffer.alloc(4);
    lenBuf.writeUInt32BE(data.length, 0);
    const crcInput = Buffer.concat([typeBuf, data]);
    const crcBuf = Buffer.alloc(4);
    crcBuf.writeUInt32BE(crc32(crcInput), 0);
    return Buffer.concat([lenBuf, typeBuf, data, crcBuf]);
}

function encodePng(width, height, rgba, includeAlpha) {
    const signature = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
    const ihdr = Buffer.alloc(13);
    ihdr.writeUInt32BE(width, 0);
    ihdr.writeUInt32BE(height, 4);
    ihdr[8] = 8;
    ihdr[9] = includeAlpha ? 6 : 2;
    ihdr[10] = 0;
    ihdr[11] = 0;
    ihdr[12] = 0;

    const bytesPerPixel = includeAlpha ? 4 : 3;
    const raw = Buffer.alloc((width * bytesPerPixel + 1) * height);

    for (let y = 0; y < height; y++) {
        const rowStart = y * (width * bytesPerPixel + 1);
        raw[rowStart] = 0;
        for (let x = 0; x < width; x++) {
            const srcIdx = (y * width + x) * 4;
            const dstIdx = rowStart + 1 + x * bytesPerPixel;
            raw[dstIdx] = rgba[srcIdx];
            raw[dstIdx + 1] = rgba[srcIdx + 1];
            raw[dstIdx + 2] = rgba[srcIdx + 2];
            if (includeAlpha) {
                raw[dstIdx + 3] = rgba[srcIdx + 3];
            }
        }
    }

    const compressed = zlib.deflateSync(raw, { level: 9 });
    return Buffer.concat([
        signature,
        makeChunk('IHDR', ihdr),
        makeChunk('IDAT', compressed),
        makeChunk('IEND', Buffer.alloc(0)),
    ]);
}

const targets = [
    { filename: 'icon-192.png', size: 192, capScale: 2, bgHex: '#0f172a', includeAlpha: true, safeMargin: false },
    { filename: 'icon-512.png', size: 512, capScale: 5, bgHex: '#0f172a', includeAlpha: true, safeMargin: false },
    { filename: 'icon-maskable-192.png', size: 192, capScale: 2, bgHex: '#0f172a', includeAlpha: false, safeMargin: true },
    { filename: 'icon-maskable-512.png', size: 512, capScale: 4, bgHex: '#0f172a', includeAlpha: false, safeMargin: true },
    { filename: 'apple-touch-icon-180.png', size: 180, capScale: 2, bgHex: '#0f172a', includeAlpha: false, safeMargin: false },
];

for (const t of targets) {
    const rgba = renderAdminShieldIcon(t);
    const png = encodePng(t.size, t.size, rgba, t.includeAlpha);
    const outPath = path.join(outDir, t.filename);
    fs.writeFileSync(outPath, png);
    console.log(`Generado admin/${t.filename} (${t.size}x${t.size}, ${t.includeAlpha ? 'RGBA' : 'RGB opaco'}, ${png.length} bytes)`);
}

const badgeRgba = renderNotificationBadge(96);
const badgePng = encodePng(96, 96, badgeRgba, true);
fs.writeFileSync(path.join(outDir, 'badge-96.png'), badgePng);
console.log(`Generado admin/badge-96.png (96x96, RGBA monocromo, ${badgePng.length} bytes)`);
