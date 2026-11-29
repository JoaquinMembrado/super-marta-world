/* Super Marta World — Codificador QR ISO/IEC 18004 puro en JS Vanilla (Versiones 1–10, nivel H por defecto)
 * 100% local, cero dependencias externas, compatible con CSP script-src 'self'.
 */
(function (root) {
    'use strict';

    // Tablas GF(256) con polinomio primitivo 0x11D (x^8 + x^4 + x^3 + x^2 + 1)
    var GF_EXP = new Uint8Array(512);
    var GF_LOG = new Uint8Array(256);
    (function initGaloisTables() {
        var x = 1;
        for (var i = 0; i < 255; i++) {
            GF_EXP[i] = x;
            GF_LOG[x] = i;
            x <<= 1;
            if (x & 0x100) {
                x ^= 0x11D;
            }
        }
        for (var j = 255; j < 512; j++) {
            GF_EXP[j] = GF_EXP[j - 255];
        }
    })();

    function gfMul(a, b) {
        if (a === 0 || b === 0) {
            return 0;
        }
        return GF_EXP[GF_LOG[a] + GF_LOG[b]];
    }

    function rsGeneratorPoly(degree) {
        var poly = new Uint8Array([1]);
        for (var i = 0; i < degree; i++) {
            var next = new Uint8Array(poly.length + 1);
            var alpha = GF_EXP[i];
            for (var j = 0; j < poly.length; j++) {
                next[j] ^= poly[j];
                next[j + 1] ^= gfMul(poly[j], alpha);
            }
            poly = next;
        }
        return poly;
    }

    function rsComputeRemainder(data, ecCount) {
        var gen = rsGeneratorPoly(ecCount);
        var rem = new Uint8Array(ecCount);
        for (var i = 0; i < data.length; i++) {
            var factor = data[i] ^ rem[0];
            for (var j = 0; j < ecCount - 1; j++) {
                rem[j] = rem[j + 1] ^ gfMul(gen[j + 1], factor);
            }
            rem[ecCount - 1] = gfMul(gen[ecCount], factor);
        }
        return rem;
    }

    // Bits de nivel ECC según ISO/IEC 18004 Tabla 12
    var ECC_FORMAT_BITS = {
        L: 1, // 01
        M: 0, // 00
        Q: 3, // 11
        H: 2  // 10
    };

    // ISO/IEC 18004 Tabla 9 (Versiones 1..10)
    // Entrada: [totalDataCW, ecPerBlock, g1Blocks, g1DataCW, g2Blocks, g2DataCW]
    var EC_TABLE = {
        L: [
            null,
            [19, 7, 1, 19, 0, 0],
            [34, 10, 1, 34, 0, 0],
            [55, 15, 1, 55, 0, 0],
            [80, 20, 1, 80, 0, 0],
            [108, 26, 1, 108, 0, 0],
            [136, 18, 2, 68, 0, 0],
            [156, 20, 2, 78, 0, 0],
            [194, 24, 2, 97, 0, 0],
            [232, 30, 2, 116, 0, 0],
            [274, 18, 2, 68, 2, 69]
        ],
        M: [
            null,
            [16, 10, 1, 16, 0, 0],
            [28, 16, 1, 28, 0, 0],
            [44, 26, 1, 44, 0, 0],
            [64, 18, 2, 32, 0, 0],
            [86, 24, 2, 43, 0, 0],
            [108, 16, 4, 27, 0, 0],
            [124, 18, 4, 31, 0, 0],
            [154, 22, 2, 38, 2, 39],
            [182, 22, 3, 36, 2, 37],
            [216, 26, 4, 43, 1, 44]
        ],
        Q: [
            null,
            [13, 13, 1, 13, 0, 0],
            [22, 22, 1, 22, 0, 0],
            [34, 18, 2, 17, 0, 0],
            [48, 26, 2, 24, 0, 0],
            [62, 18, 2, 15, 2, 16],
            [76, 24, 4, 19, 0, 0],
            [88, 18, 2, 14, 4, 15],
            [110, 22, 4, 18, 2, 19],
            [132, 20, 4, 16, 4, 17],
            [154, 24, 6, 19, 2, 20]
        ],
        H: [
            null,
            [9, 17, 1, 9, 0, 0],
            [16, 28, 1, 16, 0, 0],
            [26, 22, 2, 13, 0, 0],
            [36, 16, 4, 9, 0, 0],
            [46, 22, 2, 11, 2, 12],
            [60, 28, 4, 15, 0, 0],
            [66, 26, 4, 13, 1, 14],
            [86, 26, 4, 14, 2, 15],
            [100, 24, 4, 12, 4, 13],
            [122, 28, 6, 15, 2, 16]
        ]
    };

    // Centros de patrones de alineamiento para Versiones 1..10 (ISO/IEC 18004 Anexo E)
    var ALIGNMENT_CENTERS = [
        null,
        [],
        [6, 18],
        [6, 22],
        [6, 26],
        [6, 30],
        [6, 34],
        [6, 22, 38],
        [6, 24, 42],
        [6, 26, 46],
        [6, 28, 50]
    ];

    function utf8Bytes(str) {
        if (typeof TextEncoder !== 'undefined') {
            return Array.from(new TextEncoder().encode(str));
        }
        var bytes = [];
        for (var i = 0; i < str.length; i++) {
            var code = str.charCodeAt(i);
            if (code >= 0xD800 && code <= 0xDBFF && i + 1 < str.length) {
                var low = str.charCodeAt(i + 1);
                if (low >= 0xDC00 && low <= 0xDFFF) {
                    code = 0x10000 + ((code - 0xD800) << 10) + (low - 0xDC00);
                    i++;
                }
            }
            if (code < 0x80) {
                bytes.push(code);
            } else if (code < 0x800) {
                bytes.push(0xC0 | (code >> 6), 0x80 | (code & 0x3F));
            } else if (code < 0x10000) {
                bytes.push(0xE0 | (code >> 12), 0x80 | ((code >> 6) & 0x3F), 0x80 | (code & 0x3F));
            } else {
                bytes.push(
                    0xF0 | (code >> 18),
                    0x80 | ((code >> 12) & 0x3F),
                    0x80 | ((code >> 6) & 0x3F),
                    0x80 | (code & 0x3F)
                );
            }
        }
        return bytes;
    }

    function pushBits(bits, value, count) {
        for (var i = count - 1; i >= 0; i--) {
            bits.push((value >>> i) & 1);
        }
    }

    function selectVersion(byteLength, eccLevel) {
        var table = EC_TABLE[eccLevel];
        for (var v = 1; v <= 10; v++) {
            var countBits = v <= 9 ? 8 : 16;
            var requiredBits = 4 + countBits + byteLength * 8;
            var capacityBits = table[v][0] * 8;
            if (requiredBits <= capacityBits) {
                return v;
            }
        }
        throw new RangeError('El texto excede la capacidad máxima soportada (QR Versión 10, nivel ' + eccLevel + ').');
    }

    function buildDataCodewords(bytes, version, totalDataCW) {
        var bits = [];
        var countBits = version <= 9 ? 8 : 16;

        // Modo Byte (0100) + longitud + bytes UTF-8
        pushBits(bits, 0x4, 4);
        pushBits(bits, bytes.length, countBits);
        for (var i = 0; i < bytes.length; i++) {
            pushBits(bits, bytes[i], 8);
        }

        // Terminador de hasta 4 ceros
        var capacityBits = totalDataCW * 8;
        var terminatorLen = Math.min(4, capacityBits - bits.length);
        pushBits(bits, 0, terminatorLen);

        // Alinear a múltiplo de 8 bits
        while (bits.length % 8 !== 0) {
            bits.push(0);
        }

        var codewords = new Uint8Array(totalDataCW);
        var cwIdx = 0;
        for (var b = 0; b < bits.length; b += 8) {
            var val = 0;
            for (var k = 0; k < 8; k++) {
                val = (val << 1) | bits[b + k];
            }
            codewords[cwIdx++] = val;
        }

        // Relleno alterno 0xEC / 0x11
        var padBytes = [0xEC, 0x11];
        var padIdx = 0;
        while (cwIdx < totalDataCW) {
            codewords[cwIdx++] = padBytes[padIdx];
            padIdx ^= 1;
        }

        return codewords;
    }

    function buildFinalBitStream(dataCW, spec) {
        var ecPerBlock = spec[1];
        var g1Blocks = spec[2];
        var g1DataCW = spec[3];
        var g2Blocks = spec[4];
        var g2DataCW = spec[5];

        var dataBlocks = [];
        var ecBlocks = [];
        var offset = 0;
        var i;

        for (i = 0; i < g1Blocks; i++) {
            var block1 = dataCW.subarray(offset, offset + g1DataCW);
            offset += g1DataCW;
            dataBlocks.push(block1);
            ecBlocks.push(rsComputeRemainder(block1, ecPerBlock));
        }
        for (i = 0; i < g2Blocks; i++) {
            var block2 = dataCW.subarray(offset, offset + g2DataCW);
            offset += g2DataCW;
            dataBlocks.push(block2);
            ecBlocks.push(rsComputeRemainder(block2, ecPerBlock));
        }

        var maxDataLen = Math.max(g1DataCW, g2DataCW);
        var interleaved = [];
        var bIdx;

        for (i = 0; i < maxDataLen; i++) {
            for (bIdx = 0; bIdx < dataBlocks.length; bIdx++) {
                if (i < dataBlocks[bIdx].length) {
                    interleaved.push(dataBlocks[bIdx][i]);
                }
            }
        }
        for (i = 0; i < ecPerBlock; i++) {
            for (bIdx = 0; bIdx < ecBlocks.length; bIdx++) {
                interleaved.push(ecBlocks[bIdx][i]);
            }
        }

        var bits = [];
        for (i = 0; i < interleaved.length; i++) {
            pushBits(bits, interleaved[i], 8);
        }
        return bits;
    }

    function createMatrix(size) {
        var grid = new Array(size);
        for (var r = 0; r < size; r++) {
            grid[r] = new Array(size);
            for (var c = 0; c < size; c++) {
                grid[r][c] = false;
            }
        }
        return grid;
    }

    function setFunctionModule(modules, isFunction, r, c, dark) {
        modules[r][c] = Boolean(dark);
        isFunction[r][c] = true;
    }

    function drawFinderWithSeparator(modules, isFunction, size, top, left) {
        for (var dr = -1; dr <= 7; dr++) {
            for (var dc = -1; dc <= 7; dc++) {
                var r = top + dr;
                var c = left + dc;
                if (r < 0 || r >= size || c < 0 || c >= size) {
                    continue;
                }
                var isBorder = dr === -1 || dr === 7 || dc === -1 || dc === 7;
                if (isBorder) {
                    setFunctionModule(modules, isFunction, r, c, false);
                } else {
                    var dist = Math.max(Math.abs(dr - 3), Math.abs(dc - 3));
                    setFunctionModule(modules, isFunction, r, c, dist !== 2);
                }
            }
        }
    }

    function drawAlignment(modules, isFunction, centerR, centerC) {
        for (var dr = -2; dr <= 2; dr++) {
            for (var dc = -2; dc <= 2; dc++) {
                var dist = Math.max(Math.abs(dr), Math.abs(dc));
                setFunctionModule(modules, isFunction, centerR + dr, centerC + dc, dist !== 1);
            }
        }
    }

    function placeFunctionPatterns(modules, isFunction, version) {
        var size = modules.length;

        // 1. Tres patrones de búsqueda + separadores
        drawFinderWithSeparator(modules, isFunction, size, 0, 0);
        drawFinderWithSeparator(modules, isFunction, size, 0, size - 7);
        drawFinderWithSeparator(modules, isFunction, size, size - 7, 0);

        // 2. Patrones de temporización (fila 6 y columna 6)
        for (var i = 8; i < size - 8; i++) {
            var dark = i % 2 === 0;
            if (!isFunction[6][i]) {
                setFunctionModule(modules, isFunction, 6, i, dark);
            }
            if (!isFunction[i][6]) {
                setFunctionModule(modules, isFunction, i, 6, dark);
            }
        }

        // 3. Patrones de alineamiento (Versiones 2..10)
        var centers = ALIGNMENT_CENTERS[version];
        for (var rIdx = 0; rIdx < centers.length; rIdx++) {
            for (var cIdx = 0; cIdx < centers.length; cIdx++) {
                var cr = centers[rIdx];
                var cc = centers[cIdx];
                // Omitir los que solapan con los 3 patrones de búsqueda
                if ((cr === 6 && cc === 6) ||
                    (cr === 6 && cc === size - 7) ||
                    (cr === size - 7 && cc === 6)) {
                    continue;
                }
                drawAlignment(modules, isFunction, cr, cc);
            }
        }

        // 4. Módulo oscuro fijo (8, 4*V + 9) => fila size - 8, col 8
        setFunctionModule(modules, isFunction, size - 8, 8, true);

        // 5. Reservar zonas de información de formato (se escriben tras elegir máscara)
        for (var k = 0; k < 9; k++) {
            if (k !== 6) {
                isFunction[8][k] = true;
                isFunction[k][8] = true;
            }
        }
        for (var m = 0; m < 8; m++) {
            isFunction[8][size - 1 - m] = true;
            if (m < 7) {
                isFunction[size - 1 - m][8] = true;
            }
        }

        // 6. Información de versión (BCH 18,6) para Versiones >= 7
        if (version >= 7) {
            drawVersionInfo(modules, isFunction, version);
        }
    }

    function computeBch(value, poly, shift) {
        var rem = value << shift;
        var polyBits = poly.toString(2).length;
        for (var i = (value << shift).toString(2).length - polyBits; i >= 0; i--) {
            if ((rem >>> (i + polyBits - 1)) & 1) {
                rem ^= (poly << i);
            }
        }
        return (value << shift) | rem;
    }

    function drawVersionInfo(modules, isFunction, version) {
        var size = modules.length;
        var bits = computeBch(version, 0x1F25, 12);
        for (var i = 0; i < 18; i++) {
            var dark = ((bits >>> i) & 1) === 1;
            var a = size - 11 + (i % 3);
            var b = Math.floor(i / 3);
            setFunctionModule(modules, isFunction, a, b, dark);
            setFunctionModule(modules, isFunction, b, a, dark);
        }
    }

    function drawFormatInfo(modules, eccLevel, maskPattern) {
        var size = modules.length;
        var data = (ECC_FORMAT_BITS[eccLevel] << 3) | maskPattern;
        var bits = computeBch(data, 0x537, 10) ^ 0x5412;

        // Copia 1 alrededor del finder superior izquierdo (bit 14 en (8,0) .. bit 0 en (0,8))
        var topLeftCoords = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]
        ];
        // Copia 2 junto al finder inferior izquierdo y superior derecho
        var splitCoords = [
            [size - 1, 8], [size - 2, 8], [size - 3, 8], [size - 4, 8],
            [size - 5, 8], [size - 6, 8], [size - 7, 8],
            [8, size - 8], [8, size - 7], [8, size - 6], [8, size - 5],
            [8, size - 4], [8, size - 3], [8, size - 2], [8, size - 1]
        ];

        for (var idx = 0; idx < 15; idx++) {
            var bitPos = 14 - idx;
            var dark = ((bits >>> bitPos) & 1) === 1;
            modules[topLeftCoords[idx][0]][topLeftCoords[idx][1]] = dark;
            modules[splitCoords[idx][0]][splitCoords[idx][1]] = dark;
        }
    }

    function placeDataBits(modules, isFunction, bits) {
        var size = modules.length;
        var bitIdx = 0;
        var upward = true;

        for (var rightCol = size - 1; rightCol >= 1; rightCol -= 2) {
            if (rightCol === 6) {
                rightCol = 5;
            }
            for (var step = 0; step < size; step++) {
                var r = upward ? (size - 1 - step) : step;
                for (var colOffset = 0; colOffset < 2; colOffset++) {
                    var c = rightCol - colOffset;
                    if (!isFunction[r][c]) {
                        var dark = bitIdx < bits.length ? bits[bitIdx] === 1 : false;
                        modules[r][c] = dark;
                        bitIdx++;
                    }
                }
            }
            upward = !upward;
        }
    }

    function maskPredicate(mask, r, c) {
        switch (mask) {
            case 0: return ((r + c) % 2) === 0;
            case 1: return (r % 2) === 0;
            case 2: return (c % 3) === 0;
            case 3: return ((r + c) % 3) === 0;
            case 4: return ((Math.floor(r / 2) + Math.floor(c / 3)) % 2) === 0;
            case 5: return (((r * c) % 2) + ((r * c) % 3)) === 0;
            case 6: return ((((r * c) % 2) + ((r * c) % 3)) % 2) === 0;
            case 7: return ((((r + c) % 2) + ((r * c) % 3)) % 2) === 0;
            default: return false;
        }
    }

    function cloneAndMask(baseModules, isFunction, maskPattern, eccLevel) {
        var size = baseModules.length;
        var grid = new Array(size);
        for (var r = 0; r < size; r++) {
            grid[r] = new Array(size);
            for (var c = 0; c < size; c++) {
                var val = baseModules[r][c];
                if (!isFunction[r][c] && maskPredicate(maskPattern, r, c)) {
                    val = !val;
                }
                grid[r][c] = val;
            }
        }
        drawFormatInfo(grid, eccLevel, maskPattern);
        return grid;
    }

    function evaluatePenalty(modules) {
        var size = modules.length;
        var penalty = 0;
        var r, c;

        // Regla 1: rachas >= 5 módulos del mismo color en filas y columnas
        for (r = 0; r < size; r++) {
            var runColorRow = modules[r][0];
            var runLenRow = 1;
            var runColorCol = modules[0][r];
            var runLenCol = 1;
            for (c = 1; c < size; c++) {
                if (modules[r][c] === runColorRow) {
                    runLenRow++;
                    if (runLenRow === 5) {
                        penalty += 3;
                    } else if (runLenRow > 5) {
                        penalty += 1;
                    }
                } else {
                    runColorRow = modules[r][c];
                    runLenRow = 1;
                }

                if (modules[c][r] === runColorCol) {
                    runLenCol++;
                    if (runLenCol === 5) {
                        penalty += 3;
                    } else if (runLenCol > 5) {
                        penalty += 1;
                    }
                } else {
                    runColorCol = modules[c][r];
                    runLenCol = 1;
                }
            }
        }

        // Regla 2: bloques 2x2 del mismo color
        for (r = 0; r < size - 1; r++) {
            for (c = 0; c < size - 1; c++) {
                var color = modules[r][c];
                if (color === modules[r][c + 1] &&
                    color === modules[r + 1][c] &&
                    color === modules[r + 1][c + 1]) {
                    penalty += 3;
                }
            }
        }

        // Regla 3: patrones 1:1:3:1:1 precedidos o seguidos por 4 módulos claros
        var finderA = [true, false, true, true, true, false, true, false, false, false, false];
        var finderB = [false, false, false, false, true, false, true, true, true, false, true];
        for (r = 0; r < size; r++) {
            for (c = 0; c <= size - 11; c++) {
                var matchRowA = true;
                var matchRowB = true;
                var matchColA = true;
                var matchColB = true;
                for (var k = 0; k < 11; k++) {
                    if (modules[r][c + k] !== finderA[k]) matchRowA = false;
                    if (modules[r][c + k] !== finderB[k]) matchRowB = false;
                    if (modules[c + k][r] !== finderA[k]) matchColA = false;
                    if (modules[c + k][r] !== finderB[k]) matchColB = false;
                }
                if (matchRowA) penalty += 40;
                if (matchRowB) penalty += 40;
                if (matchColA) penalty += 40;
                if (matchColB) penalty += 40;
            }
        }

        // Regla 4: proporción de módulos oscuros respecto al 50%
        var darkCount = 0;
        for (r = 0; r < size; r++) {
            for (c = 0; c < size; c++) {
                if (modules[r][c]) {
                    darkCount++;
                }
            }
        }
        var total = size * size;
        var darkPercent = (darkCount * 100) / total;
        var deviationSteps = Math.floor(Math.abs(darkPercent - 50) / 5);
        penalty += deviationSteps * 10;

        return penalty;
    }

    /**
     * Codifica texto UTF-8 en una matriz QR ISO/IEC 18004.
     * @param {string} text
     * @param {'L'|'M'|'Q'|'H'} [eccLevel='H']
     * @returns {{ version: number, size: number, modules: boolean[][], eccLevel: string, mask: number }}
     */
    function encode(text, eccLevel) {
        var level = (eccLevel || 'H').toUpperCase();
        if (!EC_TABLE[level]) {
            throw new Error('Nivel de corrección QR no soportado: ' + level);
        }

        var str = String(text);
        var bytes = utf8Bytes(str);
        var version = selectVersion(bytes.length, level);
        var spec = EC_TABLE[level][version];
        var size = version * 4 + 17;

        var dataCW = buildDataCodewords(bytes, version, spec[0]);
        var finalBits = buildFinalBitStream(dataCW, spec);

        var baseModules = createMatrix(size);
        var isFunction = createMatrix(size);

        placeFunctionPatterns(baseModules, isFunction, version);
        placeDataBits(baseModules, isFunction, finalBits);

        var bestMask = 0;
        var bestPenalty = Infinity;
        var bestModules = null;

        for (var mask = 0; mask < 8; mask++) {
            var candidate = cloneAndMask(baseModules, isFunction, mask, level);
            var score = evaluatePenalty(candidate);
            if (score < bestPenalty) {
                bestPenalty = score;
                bestMask = mask;
                bestModules = candidate;
            }
        }

        return {
            version: version,
            size: size,
            modules: bestModules,
            eccLevel: level,
            mask: bestMask
        };
    }

    var api = {
        encode: encode
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
    if (root) {
        root.SMWQR = api;
    }
})(typeof window !== 'undefined' ? window : (typeof globalThis !== 'undefined' ? globalThis : this));
