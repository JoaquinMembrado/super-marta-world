#!/usr/bin/env node
/**
 * Generador local sin dependencias externas de iconos PNG pixel-art para la PWA
 * de Super Marta World, rasterizando directamente los <rect> de assets/images/merengue-cap.svg
 * con escalado entero nearest-neighbor (100% nitidez 16-bit).
 *
 * Uso: node html/smw_core/scripts/generate_pwa_icons.mjs
 */

import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const htmlDir = path.resolve(__dirname, '..', '..');
const svgPath = path.join(htmlDir, 'assets', 'images', 'merengue-cap.svg');
const outDir = path.join(htmlDir, 'assets', 'icons');

fs.mkdirSync(outDir, { recursive: true });

// Parsear los <rect> originales de merengue-cap.svg (cuadrícula exacta 64x64)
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

const rects = [];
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
        rects.push({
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

if (rects.length === 0) {
    throw new Error('No se encontraron elementos <rect> en merengue-cap.svg');
}

// Rasterizar la fuente 64x64 sobre un lienzo RGBA de tamaño arbitrario con escala entera
function renderIcon({ size, scale, bgHex, opaqueOnly }) {
    const rgba = Buffer.alloc(size * size * 4, 0);

    if (bgHex) {
        const [br, bg, bb] = parseHexColor(bgHex);
        for (let i = 0; i < size * size; i++) {
            const idx = i * 4;
            rgba[idx] = br;
            rgba[idx + 1] = bg;
            rgba[idx + 2] = bb;
            rgba[idx + 3] = 255;
        }
    }

    const drawnSize = 64 * scale;
    const offsetX = Math.floor((size - drawnSize) / 2);
    // Centrar ligeramente el gorro (caja visual real y: 10..54 -> centro en y=32, ya centrado en 64)
    const offsetY = Math.floor((size - drawnSize) / 2);

    for (const rect of rects) {
        const startX = offsetX + rect.x * scale;
        const startY = offsetY + rect.y * scale;
        const endX = Math.min(size, startX + rect.w * scale);
        const endY = Math.min(size, startY + rect.h * scale);

        for (let py = Math.max(0, startY); py < endY; py++) {
            for (let px = Math.max(0, startX); px < endX; px++) {
                const idx = (py * size + px) * 4;
                const srcA = rect.a;
                const dstA = rgba[idx + 3] / 255;
                const outA = srcA + dstA * (1 - srcA);

                if (outA <= 0) {
                    rgba[idx] = 0;
                    rgba[idx + 1] = 0;
                    rgba[idx + 2] = 0;
                    rgba[idx + 3] = 0;
                } else {
                    const outR = (rect.r * srcA + rgba[idx] * dstA * (1 - srcA)) / outA;
                    const outG = (rect.g * srcA + rgba[idx + 1] * dstA * (1 - srcA)) / outA;
                    const outB = (rect.b * srcA + rgba[idx + 2] * dstA * (1 - srcA)) / outA;
                    rgba[idx] = Math.round(outR);
                    rgba[idx + 1] = Math.round(outG);
                    rgba[idx + 2] = Math.round(outB);
                    rgba[idx + 3] = opaqueOnly ? 255 : Math.round(outA * 255);
                }
            }
        }
    }

    return rgba;
}

// Codificador PNG estándar (RFC 2083) sin dependencias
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
    ihdr[8] = 8; // bit depth
    ihdr[9] = includeAlpha ? 6 : 2; // 6 = RGBA, 2 = RGB (sin canal alfa para iOS/maskable opacos)
    ihdr[10] = 0; // compression
    ihdr[11] = 0; // filter
    ihdr[12] = 0; // interlace

    const bytesPerPixel = includeAlpha ? 4 : 3;
    const raw = Buffer.alloc((width * bytesPerPixel + 1) * height);

    for (let y = 0; y < height; y++) {
        const rowStart = y * (width * bytesPerPixel + 1);
        raw[rowStart] = 0; // filter type None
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
    // purpose: "any" — fondo transparente, escalado entero exacto (3x y 8x)
    { filename: 'icon-192.png', size: 192, scale: 3, bgHex: null, includeAlpha: true },
    { filename: 'icon-512.png', size: 512, scale: 8, bgHex: null, includeAlpha: true },
    // purpose: "maskable" — fondo opaco #152b59 (RGB sin alfa) y zona segura > 20% por cada lado
    { filename: 'icon-maskable-192.png', size: 192, scale: 2, bgHex: '#152b59', includeAlpha: false },
    { filename: 'icon-maskable-512.png', size: 512, scale: 5, bgHex: '#152b59', includeAlpha: false },
    // apple-touch-icon — 180x180 fondo opaco #152b59 (RGB sin alfa para evitar esquinas negras en iOS)
    { filename: 'apple-touch-icon-180.png', size: 180, scale: 2, bgHex: '#152b59', includeAlpha: false },
];

for (const t of targets) {
    const rgba = renderIcon({
        size: t.size,
        scale: t.scale,
        bgHex: t.bgHex,
        opaqueOnly: !t.includeAlpha,
    });
    const png = encodePng(t.size, t.size, rgba, t.includeAlpha);
    const outPath = path.join(outDir, t.filename);
    fs.writeFileSync(outPath, png);
    console.log(`Generado ${t.filename} (${t.size}x${t.size}, ${t.includeAlpha ? 'RGBA' : 'RGB opaco'}, ${png.length} bytes)`);
}
