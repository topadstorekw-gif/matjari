// الدول المسموح بها وأعلامها - ملف مشترك بين المتجر ولوحة التحكم
// len: عدد أرقام الجوال بدون رمز الدولة، starts: الأرقام التي يبدأ بها الجوال
const COUNTRIES = [
  { code: 'KW', name: 'الكويت',   dial: '965', len: 8, starts: '4 أو 5 أو 6 أو 9', pattern: /^[4569]\d{7}$/, ph: '5XXXXXXX' },
  { code: 'SA', name: 'السعودية', dial: '966', len: 9, starts: '5',                pattern: /^5\d{8}$/,     ph: '5XXXXXXXX' },
  { code: 'AE', name: 'الإمارات', dial: '971', len: 9, starts: '5',                pattern: /^5\d{8}$/,     ph: '5XXXXXXXX' },
  { code: 'QA', name: 'قطر',      dial: '974', len: 8, starts: '3 أو 5 أو 6 أو 7', pattern: /^[3567]\d{7}$/, ph: '3XXXXXXX' },
  { code: 'OM', name: 'عُمان',    dial: '968', len: 8, starts: '7 أو 9',           pattern: /^[79]\d{7}$/,   ph: '9XXXXXXX' }
];

// التقسيمات الإدارية لكل دولة (تظهر في عنوان الشحن)
const REGIONS = {
  KW: { label: 'المحافظة', list: ['العاصمة', 'حولي', 'الفروانية', 'الأحمدي', 'الجهراء', 'مبارك الكبير'] },
  SA: { label: 'المنطقة الإدارية', list: ['الرياض', 'مكة المكرمة', 'المدينة المنورة', 'القصيم', 'المنطقة الشرقية', 'عسير', 'تبوك', 'حائل', 'الحدود الشمالية', 'جازان', 'نجران', 'الباحة', 'الجوف'] },
  AE: { label: 'الإمارة', list: ['أبوظبي', 'دبي', 'الشارقة', 'عجمان', 'أم القيوين', 'رأس الخيمة', 'الفجيرة'] },
  QA: { label: 'البلدية', list: ['الدوحة', 'الريان', 'الوكرة', 'الخور', 'الظعاين', 'أم صلال', 'الشمال', 'الشحانية'] },
  OM: { label: 'المحافظة', list: ['مسقط', 'ظفار', 'مسندم', 'البريمي', 'الداخلية', 'شمال الباطنة', 'جنوب الباطنة', 'جنوب الشرقية', 'شمال الشرقية', 'الظاهرة', 'الوسطى'] }
};

// أعلام مرسومة SVG (تظهر على كل الأنظمة، بخلاف إيموجي الأعلام في ويندوز)
function flagSVG(code) {
  const v = 'viewBox="0 0 30 20" aria-hidden="true"';
  switch (code) {
    case 'KW': return `<svg ${v}><rect width="30" height="6.67" fill="#007a3d"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#ce1126"/><polygon points="0,0 9,6.67 9,13.33 0,20" fill="#000"/></svg>`;
    case 'SA': return `<svg ${v}><rect width="30" height="20" fill="#006c35"/><path d="M8 7.5h14M9.5 9.5h11M8 7.5c1 1.2 2 1.2 3 0m2 0c1 1.2 2 1.2 3 0m2 0c1 1.2 2 1.2 3 0" stroke="#fff" stroke-width=".9" fill="none"/><path d="M8.5 13.5h12.5l1.2-.8" stroke="#fff" stroke-width="1" fill="none"/></svg>`;
    case 'AE': return `<svg ${v}><rect width="30" height="6.67" fill="#00732f"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/><rect width="8" height="20" fill="#ff0000"/></svg>`;
    case 'QA': {
      let pts = '0,0 ';
      const n = 9, h = 20 / n;
      for (let k = 0; k < n; k++) pts += `8,${(k * h).toFixed(2)} 11.5,${(k * h + h / 2).toFixed(2)} `;
      pts += '8,20 0,20';
      return `<svg ${v}><rect width="30" height="20" fill="#8a1538"/><polygon points="${pts}" fill="#fff"/></svg>`;
    }
    case 'OM': return `<svg ${v}><rect width="30" height="20" fill="#db161b"/><rect x="8.5" width="21.5" height="6.67" fill="#fff"/><rect x="8.5" y="13.33" width="21.5" height="6.67" fill="#008000"/><path d="M2.5 3.2l3 3M5.5 3.2l-3 3M4 2.5v3" stroke="#fff" stroke-width=".8"/></svg>`;
  }
  return '';
}

