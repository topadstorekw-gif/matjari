// نقطة البيع: رسم الباركود SVG للملصقات (EAN-13 للأرقام الصحيحة من 13 رقماً، وإلا Code128)
const PosBarcode = (function () {
  // ===== EAN-13 =====
  const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
  const G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
  const R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
  const PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

  function eanCheck(d12) {
    let s = 0;
    for (let i = 0; i < 12; i++) s += +d12[i] * (i % 2 ? 3 : 1);
    return (10 - s % 10) % 10;
  }
  function isEan13(code) {
    return /^\d{13}$/.test(code) && eanCheck(code.slice(0, 12)) === +code[12];
  }
  function ean13Bits(code) {
    const p = PARITY[+code[0]];
    let bits = '101';
    for (let i = 1; i <= 6; i++) bits += (p[i - 1] === 'L' ? L : G)[+code[i]];
    bits += '01010';
    for (let i = 7; i <= 12; i++) bits += R[+code[i]];
    return bits + '101';
  }

  // ===== Code128 (B ثم C للأرقام الطويلة) =====
  const P128 = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232', '2331112'];

  function code128Values(text) {
    // أرقام فقط وطولها زوجي ≥ 4: الطقم C (أقصر)، وإلا الطقم B
    if (/^\d+$/.test(text) && text.length >= 4 && text.length % 2 === 0) {
      const v = [105];
      for (let i = 0; i < text.length; i += 2) v.push(+text.substr(i, 2));
      return v;
    }
    const v = [104];
    for (const ch of text) {
      const c = ch.charCodeAt(0);
      if (c < 32 || c > 126) throw new Error('حرف غير مدعوم في الباركود');
      v.push(c - 32);
    }
    return v;
  }
  function code128Bits(text) {
    const v = code128Values(text);
    let sum = v[0];
    for (let i = 1; i < v.length; i++) sum += v[i] * i;
    v.push(sum % 103, 106);
    let bits = '';
    for (const x of v) {
      const w = P128[x];
      for (let i = 0; i < w.length; i++) bits += (i % 2 ? '0' : '1').repeat(+w[i]);
    }
    return bits;
  }

  /** يرجع سلسلة البتات (1 = خط أسود) */
  function bits(code) {
    code = String(code || '').trim();
    return isEan13(code) ? ean13Bits(code) : code128Bits(code);
  }

  /** SVG بعرض نسبي (يتمدد لعرض الحاوية) */
  function svg(code, opts = {}) {
    const b = bits(code);
    const quiet = 10, h = opts.height || 50;
    let x = quiet, rects = '';
    for (let i = 0; i < b.length;) {
      if (b[i] === '1') {
        let j = i;
        while (j < b.length && b[j] === '1') j++;
        rects += `<rect x="${x + i}" y="0" width="${j - i}" height="${h}"/>`;
        i = j;
      } else i++;
    }
    const w = b.length + quiet * 2;
    return `<svg class="bc" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none" shape-rendering="crispEdges"><rect width="${w}" height="${h}" fill="#fff"/><g fill="#000">${rects}</g></svg>`;
  }

  return { svg, bits, isEan13, eanCheck };
})();
if (typeof module !== 'undefined') module.exports = PosBarcode;
