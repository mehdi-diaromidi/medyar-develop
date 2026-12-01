# Builds the static mockups of «باشگاه فشار خون مدیار» (desktop, 1440px) from one set of sample data.
# Real nursing CSS + theme font + plugin icons, so the pages look like the live nursing panels.
# Run:  python -I gen.py   then   python -I render.py
import io, json, os

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, 'build')
os.makedirs(OUT, exist_ok=True)
ICONS = json.load(io.open(os.path.join(HERE, 'kit', 'icons.json'), encoding='utf-8'))
import sys as _sys
_sys.path.insert(0, os.path.join(HERE, 'kit'))
from icons_new import NEW as NEW_ICONS, svg as _svg  # new club icons (same style as mns_icon)
for _k, (_lab, _path) in NEW_ICONS.items():
    ICONS[_k] = _svg(_path)
    io.open(os.path.join(HERE, 'icons', _k + '.svg'), 'w', encoding='utf-8').write(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">%s</svg>' % _path)
R = '../../../../'  # build/ -> repo root

CSS = [
    R + 'wp-content/plugins/affiliate-referral/assets/css/public.css',
    R + 'wp-content/plugins/medyar-nursing-services/assets/css/public.css',
    R + 'wp-content/plugins/medyar-nursing-services/assets/css/dropdown.css',
    R + 'wp-content/plugins/medyar-nursing-services/assets/css/fields.css',
    R + 'wp-content/plugins/medyar-nursing-services/assets/css/headers.css',
    '../kit/kit.css',
]

FA = str.maketrans('0123456789', '۰۱۲۳۴۵۶۷۸۹')


def fa(v):
    return str(v).translate(FA)


def money(n):
    return fa('{:,}'.format(n).replace(',', '٬'))


def ic(name):
    return ICONS[name]


# ------------------------------------------------------------------ sample data
DOC = {'name': 'دکتر مهدی سعادت', 'spec': 'متخصص قلب و عروق', 'city': 'تهران', 'ini': 'م'}
PAT = {'name': 'علی احمدی', 'phone': '۰۹۱۲ ۳۴۵ ۶۷۸۹'}
PRICE = 1500000
TIMES = ['۸:۰۰', '۱۲:۰۰', '۱۶:۰۰', '۲۲:۰۰']
# (day, slot, right sys/dia, left sys/dia, pulse, state, symptoms) ; None = no data
READ = [
    (1, 0, (148, 94), (144, 92), 78, 'بعد از خواب', ''),
    (1, 1, (142, 90), (139, 88), 82, 'استراحت', ''),
    (1, 2, (151, 96), (147, 93), 88, 'استرس', 'سردرد'),
    (1, 3, None, None, None, '', ''),
    (2, 0, (146, 93), (143, 90), 76, 'بعد از خواب', ''),
    (2, 1, (140, 89), (137, 86), 80, 'بعد از غذا یا قهوه', ''),
    (2, 2, (149, 95), (145, 91), 84, 'استراحت', ''),
    (2, 3, (144, 91), (141, 89), 79, 'استراحت', ''),
]


# ------------------------------------------------------------------ shell
NAV = {
    'patient': [('dashboard', 'داشبورد', 'home'), ('course', 'دورهٔ فعلی', 'bp-monitor'), ('courses', 'دوره‌های من', 'list')],
    'doctor': [('dashboard', 'داشبورد', 'home'), ('patients', 'بیماران من', 'users'), ('invite', 'معرفی بیمار', 'link-invite'),
               ('ratings', 'امتیازهای من', 'star'), ('finance', 'مالی', 'earnings'), ('profile', 'پروفایل', 'user')],
}
ROLE = {'patient': 'باشگاه فشار خون', 'doctor': 'پنل پزشک باشگاه'}
WHO = {'patient': (PAT['name'], PAT['phone']), 'doctor': (DOC['name'], '۰۹۱۲ ۸۷۶ ۵۴۳۲')}


def head(title):
    links = ''.join('<link rel="stylesheet" href="%s">' % h for h in CSS)
    return ('<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>%s</title>%s</head><body>' % (title, links))


def label(code, title, note=''):
    return '<div class="mk-label"><b>%s</b><span>%s</span><span>%s</span></div>' % (code, title, note)


def site():
    return ('<div class="mk-site"><div class="mk-site__in"><span class="mk-site__logo">مدیار</span>'
            '<span>هدر سایت (قالب)</span></div></div>')


def shell(panel, active, body):
    name, phone = WHO[panel]
    items = ''
    for slug, lab, icon in NAV[panel]:
        on = slug == active
        items += ('<li class="%s"><a href="#"%s><span class="mns-dash__nav-icon">%s</span>'
                  '<span class="mns-dash__nav-label">%s</span><i class="mns-dash__nav-arrow"></i></a></li>'
                  % ('is-active' if on else '', ' aria-current="page"' if on else '', ic(icon), lab))
    items += ('<li class="mns-dash__nav-exit"><a href="#"><span class="mns-dash__nav-icon">%s</span>'
              '<span class="mns-dash__nav-label">پنل مدیار</span><i class="mns-dash__nav-arrow"></i></a></li>' % ic('grid'))
    items += ('<li class="mns-dash__nav-logout"><a href="#"><span class="mns-dash__nav-icon">%s</span>'
              '<span class="mns-dash__nav-label">خروج از حساب</span><i class="mns-dash__nav-arrow"></i></a></li>' % ic('logout'))
    return ('<div class="mns-dash" dir="rtl"><aside class="mns-dash__sidebar"><div class="mns-dash__sidebar-header">'
            '<span class="mns-dash__role-badge">%s</span>'
            '<div class="mns-dash__user-avatar"><span class="mns-dash__user-avatar-fallback">%s</span></div>'
            '<div class="mns-dash__user-name">%s</div><div class="mns-dash__user-phone" dir="ltr">%s</div>'
            '<div class="mns-dash__sidebar-header-icons"><img src="%swp-content/themes/dr-plus/assets/images/science-group-icons.svg" alt=""></div>'
            '</div><div class="mns-dash__sidebar-body"><nav class="mns-dash__nav"><ul>%s</ul></nav></div></aside>'
            '<main class="mns-dash__main">%s</main></div>'
            % (ROLE[panel], ic('user'), name, phone, R, items, body))


def ph(title, icon, lead='', actions='', back='', badge=''):
    out = '<header class="mns-page-header">'
    if back:
        out += '<p class="mns-breadcrumb"><a href="#"><span class="mns-breadcrumb__icon">%s</span>%s</a></p>' % (ic('chevron'), back)
    out += '<div class="arp-refs__head mns-page-header__row"><div class="arp-refs__intro mns-page-header__intro">'
    if badge:
        out += '<div class="mns-page-header__badge">%s</div>' % badge
    out += ('<h1 class="arp-refs__title mns-page-header__title"><span class="arp-refs__title-icon mns-page-header__title-icon">%s</span>'
            '<span class="arp-refs__title-text mns-page-header__title-text">%s</span></h1>' % (ic(icon), title))
    if lead:
        out += '<p class="arp-refs__lead mns-page-header__lead">%s</p>' % lead
    out += '</div>'
    if actions:
        out += '<div class="mns-page-header__actions">%s</div>' % actions
    return out + '</div></header>'


def page(fname, code, title, note, html):
    doc = head(title) + label(code, title, note) + html + '</body></html>'
    io.open(os.path.join(OUT, fname + '.html'), 'w', encoding='utf-8').write(doc)


# ------------------------------------------------------------------ real nursing form parts (same markup as the nurse signup form)
def fld(lab, val='', icon='user', req=True, sel=False, ph='', dis=False, ltr=False, menu=None):
    """sel=True renders the dropdown the way public.js enhances it (.arp-select + trigger); menu=[...] shows it open with search."""
    star = '<span class="mns-req" aria-hidden="true">*</span>' if req else ''
    ctrl = 'arp-field-block__control' + (' arp-field-block__control--select' if sel else '') + (' is-filled' if sel and val else '') + (' is-open' if menu else '')
    if sel:
        m = ''
        if menu:
            m = ('<ul class="arp-select__menu is-open" role="listbox"><li class="arp-select__search"><input class="arp-select__search-input" placeholder="جست‌وجو…" value="%s"></li>%s</ul>'
                 % (menu[0], ''.join('<li class="arp-select__option%s">%s</li>' % (' is-selected' if o == val else '', o) for o in menu[1:])))
        inner = ('<select class="arp-select-native" data-mns-enhanced="1"><option>%s</option></select><div class="arp-select">'
                 '<button type="button" class="arp-select__trigger%s">%s</button>%s</div><span class="arp-field-block__chevron">%s</span>'
                 % (val, '' if val else ' is-placeholder', val or 'انتخاب کنید', m, ic('chevron-down')))
    else:
        inner = '<input type="text" value="%s" placeholder="%s"%s%s>' % (val, ph, ' dir="ltr"' if ltr else '', ' disabled' if dis else '')
    return ('<label class="mns-field-block"><span class="mns-field-block__label">%s%s</span><span class="%s">'
            '<span class="arp-field-block__icon">%s</span>%s</span></label>' % (lab, star, ctrl, ic(icon), inner))


def area(lab, ph, req=False):
    star = '<span class="mns-req" aria-hidden="true">*</span>' if req else ''
    return ('<label class="mns-field-block"><span class="mns-field-block__label">%s%s</span><span class="arp-field-block__control arp-field-block__control--textarea">'
            '<textarea rows="3" placeholder="%s"></textarea></span></label>' % (lab, star, ph))


def radios(lab, opts, on, req=True):
    star = '<span class="mns-req" aria-hidden="true">*</span>' if req else ''
    return ('<div class="mns-field-block"><span class="mns-field-block__label">%s%s</span><span class="arp-field-block__control mns-na__gender">%s</span></div>'
            % (lab, star, ''.join('<label class="mns-na__opt"><input type="radio"%s><span>%s</span></label>' % (' checked' if o == on else '', o) for o in opts)))


def row(*cells, cols=2):
    return '<div class="mns-na__row" style="grid-template-columns:repeat(%d,minmax(0,1fr))">%s</div>' % (cols, ''.join(cells))


# ------------------------------------------------------------------ shared pieces
STEPS = ['ثبت‌نام', 'پرداخت', 'پرونده', 'پایش اولیه', 'بررسی پزشک', 'پایش بعد از دارو', 'پایان دوره']


def track(now):
    out = '<div class="bp-track" style="--n:%d">' % len(STEPS)
    for i, s in enumerate(STEPS):
        cls = 'is-done' if i < now else ('is-now' if i == now else '')
        dot = ic('check') if i < now else fa(i + 1)
        out += '<div class="bp-track__step %s"><span class="bp-track__dot">%s</span><span class="bp-track__label">%s</span></div>' % (cls, dot, s)
    return out + '</div>'


def now_card(icon, title, text, action='', tone=''):
    return ('<div class="bp-now"><span class="bp-now__ico %s">%s</span><div><p class="bp-now__title">%s</p>'
            '<p class="bp-now__text">%s</p></div><div>%s</div></div>' % (tone, ic(icon), title, text, action))


def doc_chip(extra=''):
    return ('<div class="bp-doc"><span class="bp-doc__av">%s</span><div><b>%s</b><span>%s · %s</span></div><div>%s</div></div>'
            % (DOC['ini'], DOC['name'], DOC['spec'], DOC['city'], extra))


def chips(items, on=(), bad=()):
    return '<div class="bp-chips">%s</div>' % ''.join(
        '<span class="bp-chip%s%s">%s</span>' % (' is-on' if t in on else '', ' bp-chip--bad' if t in bad else '', t) for t in items)


STATES = ['استراحت', 'بعد از خواب', 'بعد از فعالیت', 'استرس', 'بعد از غذا یا قهوه']
SYMPTOMS = ['بدون علامت', 'سردرد', 'سرگیجه', 'تاری دید', 'تپش قلب', 'درد قفسه سینه یا تنگی نفس', 'سایر']


def bp(s, d):
    """A pressure pair always reads «systolic / diastolic» left to right, as on the device."""
    return '<bdi dir="ltr">%s/%s</bdi>' % (fa(s), fa(d))


def chart_bp(reads, w=900, h=300, future_from=99):
    """Blood pressure chart: right arm red, left arm green; systolic solid, diastolic dashed; reference 140/90."""
    pl, pr, pt, pb = 46, 16, 14, 40
    n = len(reads)
    lo, hi = 60, 180

    def X(i):
        return pl + (w - pl - pr) * (i + 0.5) / n

    def Y(v):
        return pt + (h - pt - pb) * (hi - v) / (hi - lo)

    s = '<svg class="bp-chart" viewBox="0 0 %d %d" xmlns="http://www.w3.org/2000/svg" font-family="IRANYekanXFANum" font-size="11">' % (w, h)
    for v in range(60, 181, 20):
        s += '<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="#eeeeee"/>' % (pl, w - pr, Y(v), Y(v))
        s += '<text x="%d" y="%.1f" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">%s</text>' % (pl - 8, Y(v), fa(v))
    for v in (140, 90):
        s += '<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="#b7791f" stroke-dasharray="2 4" stroke-width="1.5"/>' % (pl, w - pr, Y(v), Y(v))
    for i, r in enumerate(reads):
        d, k = r[0], r[1]
        missed = r[2] is None and i < future_from
        s += '<text x="%.1f" y="%d" fill="%s" text-anchor="middle">%s</text>' % (X(i), h - 22, '#c4c4c4' if missed else '#747474', TIMES[k])
        if missed:
            s += '<circle cx="%.1f" cy="%d" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"><title>این نوبت ثبت نشد</title></circle>' % (X(i), h - pb)
        if k == 0:
            s += '<text x="%.1f" y="%d" fill="#383838" font-weight="700" text-anchor="middle">روز %s</text>' % (X(i), h - 4, fa(d))
            if i:
                s += '<line x1="%.1f" x2="%.1f" y1="%d" y2="%d" stroke="#e6e6e6"/>' % (X(i) - (w - pl - pr) / n / 2, X(i) - (w - pl - pr) / n / 2, pt, h - pb)

    s += bridge_lines(reads, X, Y, future_from)
    return s + '</svg>'


def bridge_lines(reads, X, Y, future_from, series=None):
    """Missed reading = no text on the chart: the line jumps over it with a faint dotted bridge,
    and the slot gets a hollow grey marker on the time axis (its tooltip says «این نوبت ثبت نشد»)."""
    series = series or [(2, 0, '#d60043', False), (2, 1, '#d60043', True), (3, 0, '#16a34a', False), (3, 1, '#16a34a', True)]
    out = ''
    for idx, sub, color, dash in series:
        pts = [(i, X(i), Y(r[idx][sub] if sub is not None else r[idx])) for i, r in enumerate(reads) if r[idx] is not None]
        for a, b in zip(pts, pts[1:]):
            gap = b[0] - a[0] > 1
            if gap:
                out += '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-opacity=".45" stroke-width="1.6" stroke-dasharray="1.5 4" stroke-linecap="round"/>' % (a[1], a[2], b[1], b[2], color)
            else:
                out += '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="2.2"%s/>' % (a[1], a[2], b[1], b[2], color, ' stroke-dasharray="6 5"' if dash else '')
        for p in pts:
            out += '<circle cx="%.1f" cy="%.1f" r="3.6" fill="#fff" stroke="%s" stroke-width="2"/>' % (p[1], p[2], color)
    return out


def chart_hr(reads, w=900, h=220, future_from=99):
    pl, pr, pt, pb = 46, 16, 14, 40
    n = len(reads)
    lo, hi = 50, 110

    def X(i):
        return pl + (w - pl - pr) * (i + 0.5) / n

    def Y(v):
        return pt + (h - pt - pb) * (hi - v) / (hi - lo)

    s = '<svg class="bp-chart" viewBox="0 0 %d %d" xmlns="http://www.w3.org/2000/svg" font-family="IRANYekanXFANum" font-size="11">' % (w, h)
    for v in range(50, 111, 20):
        s += '<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="#eeeeee"/>' % (pl, w - pr, Y(v), Y(v))
        s += '<text x="%d" y="%.1f" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">%s</text>' % (pl - 8, Y(v), fa(v))
    for i, r in enumerate(reads):
        missed = r[4] is None and i < future_from
        s += '<text x="%.1f" y="%d" fill="%s" text-anchor="middle">%s</text>' % (X(i), h - 22, '#c4c4c4' if missed else '#747474', TIMES[r[1]])
        if missed:
            s += '<circle cx="%.1f" cy="%d" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>' % (X(i), h - pb)
        if r[1] == 0:
            s += '<text x="%.1f" y="%d" fill="#383838" font-weight="700" text-anchor="middle">روز %s</text>' % (X(i), h - 4, fa(r[0]))
    s += bridge_lines(reads, X, Y, future_from, [(4, None, '#114b5f', False)])
    return s + '</svg>'


LEGEND_BP = ('<div class="bp-legend"><span class="r"><i></i><b>دست راست · بالا</b></span><span class="r"><i class="dash"></i><b>دست راست · پایین</b></span>'
             '<span class="l"><i></i><b>دست چپ · بالا</b></span><span class="l"><i class="dash"></i><b>دست چپ · پایین</b></span>'
             '<span class="ref"><i class="dash"></i><b>مرز ۱۴۰ / ۹۰</b></span>'
             '<span><svg width="12" height="12" viewBox="0 0 12 12"><circle cx="6" cy="6" r="4" fill="#fff" stroke="#c4c4c4" stroke-width="2"/></svg>نوبت ثبت‌نشده (خط از رویش رد می‌شود)</span></div>')


def slot_rows(reads, now_i=None):
    out = ('<li class="bp-slot bp-slot--head"><span>نوبت</span><span>زمان ثبت</span><span>دست راست</span><span>دست چپ</span>'
           '<span>ضربان</span><span>حالت</span></li>')
    for i, r in enumerate(reads):
        if r[1] == 0:
            out += '<li class="bp-day">روز %s<span class="bp-small">%s</span></li>' % (fa(r[0]), '۱۴۰۵/۰۹/۱%s' % fa(r[0] - 1))
        if now_i is not None and i == now_i:
            out += ('<li class="bp-slot is-now"><span class="bp-slot__time">%s</span><span class="bp-slot__span">'
                    '<span class="bp-badge bp-badge--navy">%s الان باز است</span><span class="bp-small">تا %s ثبت کنید؛ فرم بالای همین صفحه است.</span></span></li>'
                    % (TIMES[r[1]], ic('clock'), TIMES[r[1]].replace(':۰۰', ':۳۰')))
            continue
        if now_i is not None and i > now_i:
            out += ('<li class="bp-slot is-later"><span class="bp-slot__time">%s</span><span class="bp-slot__span bp-small">ساعت %s باز می‌شود و پیامک یادآوری می‌گیرید.</span></li>'
                    % (TIMES[r[1]], TIMES[r[1]]))
            continue
        if r[2] is None:
            out += ('<li class="bp-slot is-missed"><span class="bp-slot__time">%s</span><span class="bp-slot__span">'
                    '<span class="bp-badge bp-badge--muted">%s ثبت نشد</span><span class="bp-small">زمان این نوبت گذشت؛ به پزشک گفته می‌شود که این نوبت داده ندارد.</span></span></li>' % (TIMES[r[1]], ic('slot-missed')))
            continue
        hh = TIMES[r[1]].split(':')[0]
        out += ('<li class="bp-slot"><span class="bp-slot__time">%s</span><span class="bp-small">%s:%s</span>'
                '<span class="bp-slot__val"><i style="background:var(--bp-right)"></i>%s</span>'
                '<span class="bp-slot__val"><i style="background:var(--bp-left)"></i>%s</span><span>%s</span><span class="bp-small">%s%s</span></li>'
                % (TIMES[r[1]], hh, fa('0' + str(4 + i)), bp(*r[2]), bp(*r[3]), fa(r[4]), r[5], (' · ' + r[6]) if r[6] else ''))
    return '<ul class="bp-slots">%s</ul>' % out


def stat(lab, val, sub=''):
    return '<div class="bp-stat"><span>%s</span><b>%s</b><small>%s</small></div>' % (lab, val, sub)


# ================================================================== PATIENT
def p01_entry():
    body = site() + ('<div class="bp-public" style="width:min(720px,calc(100%% - 32px))"><div class="bp-card" style="padding:36px">'
                     '<span class="bp-badge">باشگاه فشار خون مدیار</span>'
                     '<h1 class="bp-hero__title" style="font-size:1.5rem">ورود به باشگاه فشار خون</h1>'
                     '<p class="bp-muted" style="margin-bottom:24px">نقش خود را انتخاب کنید. هر نقش صفحه‌های خودش را دارد و بعداً همین انتخاب مستقیم شما را به پنلتان می‌برد.</p>'
                     '<div class="bp-choices">'
                     '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>بیمار هستم</b><span>فشار خونم را دو روز ثبت می‌کنم تا پزشک بررسی کند و نسخه بنویسد.</span></div><span class="bp-go">%s</span></div>'
                     '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>پزشک هستم</b><span>بعد از تأیید مدارک، لینک اختصاصی معرفی بیمار می‌گیرم و گزارش بیمارانم را می‌بینم.</span></div><span class="bp-go">%s</span></div>'
                     '</div></div></div>') % (ic('heart'), ic('chevron'), ic('id-card'), ic('chevron'))
    page('p01-entry', 'P-01', 'ورود به باشگاه (انتخاب نقش)', 'از دکمهٔ «ورود به باشگاه فشار خون» در پنل و بنر صفحهٔ اصلی', body)


def p02_invite():
    left = ('<div class="bp-card bp-hero__main"><span class="bp-badge bp-badge--navy">معرفی از طرف پزشک شما</span>'
            '<h1 class="bp-hero__title">شما از طرف پزشک خود به سامانهٔ پایش فشار خون مدیار معرفی شده‌اید.</h1>'
            '<p class="bp-muted" style="margin-bottom:22px">فشار خون خود را دو روز در خانه ثبت می‌کنید، پزشکتان گزارش را می‌بیند و برایتان دستور دارویی می‌نویسد.</p>'
            '<div class="bp-card" style="padding:16px 18px;margin-bottom:24px">%s</div>'
            '<button class="mns-submit-btn">شروع ثبت‌نام</button>'
            '<p class="bp-small" style="text-align:center;margin:12px 0 0">قبلاً در مدیار حساب دارید؟ <a href="#" style="color:var(--mns-primary)">وارد شوید</a> تا به همین پزشک وصل شوید.</p></div>'
            % doc_chip('<span class="bp-badge bp-badge--ok">%s تأییدشده</span>' % ic('check')))
    right = ('<div class="bp-card" style="padding:28px"><h2 class="bp-card__title" style="margin-bottom:8px">%s روند کار</h2>'
             '<ol class="bp-steps4">'
             '<li><i>۱</i><div><b>ثبت‌نام و پرداخت</b><span>مشخصات، بیمه و پذیرش قوانین؛ هزینهٔ دوره %s تومان</span></div></li>'
             '<li><i>۲</i><div><b>پروندهٔ اولیه</b><span>سوابق، داروها و وضعیت فعلی شما برای پزشک</span></div></li>'
             '<li><i>۳</i><div><b>دو روز پایش</b><span>روزی ۴ نوبت فشار هر دو دست و ضربان؛ سر هر نوبت پیامک می‌گیرید</span></div></li>'
             '<li><i>۴</i><div><b>نسخهٔ پزشک و پایش بعد از دارو</b><span>نسخه را در پنل می‌بینید و بعد از مصرف دارو دوباره ثبت می‌کنید</span></div></li>'
             '</ol></div>' % (ic('list'), money(PRICE)))
    body = site() + '<div class="bp-public"><div class="bp-hero">%s%s</div></div>' % (left, right)
    page('p02-invite', 'P-02', 'صفحهٔ لینک معرفی پزشک', 'medyarco.com/bp/DR-7KQ2M', body)


def p03_signup():
    rules = ('<div style="border:1px solid var(--mns-border);border-radius:12px;padding:14px 16px;height:150px;overflow:hidden;font-size:.8125rem;line-height:2;color:var(--mns-muted-strong);margin-bottom:16px">'
             '۱. این سامانه برای پایش فشار خون در خانه است و پایش اورژانسی یا لحظه‌ای نیست. در صورت علائم شدید با ۱۱۵ تماس بگیرید.<br>'
             '۲. اطلاعات پزشکی شما فقط برای پزشک همین دوره و مدیر مدیار قابل مشاهده است.<br>'
             '۳. بعد از پرداخت و شروع پایش، دوره قابل لغو نیست.<br>۴. ...متن کامل را کارفرما می‌دهد.</div>')
    body = ph('عضویت در باشگاه فشار خون', 'user-plus', 'مشخصات خود را یک بار وارد کنید. بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.')
    body += ('<div class="bp-sheet">'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title">مشخصات فردی</h2></div>'
             '<div class="bp-fields">'
             '<div class="bp-f"><label>نام<span class="req">*</span></label><div class="bp-in">علی</div></div>'
             '<div class="bp-f"><label>نام خانوادگی<span class="req">*</span></label><div class="bp-in">احمدی</div></div>'
             '<div class="bp-f"><label>کد ملی<span class="req">*</span></label><div class="bp-in" dir="ltr" style="justify-content:flex-end">۰۰۱۲۳۴۵۶۷۸</div></div>'
             '<div class="bp-f"><label>تاریخ تولد<span class="req">*</span></label><div class="bp-in">۱۳۵۱/۰۴/۲۰ %s</div></div>'
             '<div class="bp-f"><label>جنسیت<span class="req">*</span></label><div class="bp-yn" style="width:100%%;height:50px;border-radius:16px"><span class="is-on">مرد</span><span>زن</span></div></div>'
             '<div class="bp-f"><label>موبایل</label><div class="bp-in" style="background:#fafafa;color:var(--mns-muted-strong)">%s %s</div></div>'
             '</div></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title">بیمه</h2></div>'
             '<div class="bp-fields">'
             '<div class="bp-f"><label>بیمهٔ پایه<span class="req">*</span></label><div class="bp-in">تأمین اجتماعی %s</div></div>'
             '<div class="bp-f"><label>شمارهٔ بیمه</label><div class="bp-in is-empty">اختیاری</div></div>'
             '<div class="bp-f"><label>بیمهٔ تکمیلی</label><div class="bp-in is-empty">ندارم %s</div></div>'
             '</div></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title">پزشک شما</h2></div>%s'
             '<p class="bp-small" style="margin:12px 0 0">این پزشک از لینک معرفی مشخص شده و در طول دوره عوض نمی‌شود.</p></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title">قوانین و رضایت‌نامه</h2></div>%s'
             '<span class="bp-check is-on"><i></i>قوانین و رضایت‌نامهٔ پایش و اشتراک اطلاعات پزشکی را خواندم و می‌پذیرم.</span></div>'
             '<div class="bp-sticky"><span class="bp-small">بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.</span>'
             '<button class="mns-submit-btn" style="width:auto;min-width:240px">ثبت و رفتن به پرداخت</button></div>'
             '</div>') % (ic('calendar'), ic('lock'), PAT['phone'], ic('chevron-down'), ic('chevron-down'), doc_chip(), rules)
    page('p03-signup', 'P-03', 'عضویت بیمار در باشگاه', 'بعد از ورود با موبایل (OTP سایت)', shell('patient', 'course', body))


def course_head(badge, now_step):
    return (ph('دورهٔ پایش فشار خون', 'bp-monitor', 'دورهٔ شمارهٔ ۳ · پزشک: %s' % DOC['name'], badge=badge)
            + '<div class="bp-card" style="margin-bottom:24px">%s</div>' % track(now_step))


def p04_pay():
    pay = ('<div class="bp-card"><div class="bp-card__head"><h2 class="bp-card__title">%s پرداخت هزینهٔ دوره</h2>'
           '<span style="font-size:1.375rem;font-weight:800;color:var(--mns-heading)">%s <small style="font-size:.8125rem;font-weight:500;color:var(--mns-muted-strong)">تومان</small></span></div>'
           '<div class="bp-choices" style="grid-template-columns:1fr 1fr;margin-bottom:20px">'
           '<div class="bp-choice is-on"><span class="bp-choice__ico">%s</span><div><b>درگاه بانکی</b><span>پرداخت آنلاین با زرین‌پال</span></div><span class="bp-radio"></span></div>'
           '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>کیف پول مدیار</b><span>موجودی: %s تومان</span></div><span class="bp-radio"></span></div>'
           '</div>'
           '<div class="bp-actions" style="justify-content:space-between"><span class="bp-small">بعد از پرداخت، پرونده و پایش باز می‌شود. دوره بعد از شروع پایش قابل لغو نیست.</span>'
           '<button class="mns-submit-btn" style="width:auto;min-width:260px">پرداخت %s تومان</button></div></div>'
           % (ic('card'), money(PRICE), ic('card'), ic('wallet'), money(2350000), money(PRICE)))
    inc = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s این دوره شامل</h2>'
           '<ul class="bp-steps4">'
           '<li><i>%s</i><div><b>دو روز پایش اولیه</b><span>روزی ۴ نوبت، با پیامک یادآوری</span></div></li>'
           '<li><i>%s</i><div><b>بررسی و نسخهٔ پزشک</b><span>%s</span></div></li>'
           '<li><i>%s</i><div><b>پایش بعد از دارو</b><span>۴ روز، ۱۰ نوبت</span></div></li>'
           '<li><i>%s</i><div><b>پیگیری مدیار</b><span>بررسی نتیجهٔ دارو و ثبت نتیجهٔ دوره</span></div></li></ul></div>'
           % (ic('check-circle'), ic('activity'), ic('file-text'), DOC['name'], ic('repeat'), ic('phone')))
    body = course_head('<span class="bp-badge bp-badge--warn">در انتظار پرداخت</span>', 1)
    body += '<div class="bp-grid bp-grid--side">%s%s</div>' % (pay, inc)
    page('p04-pay', 'P-04', 'دوره: در انتظار پرداخت', 'پرداخت داخل صفحهٔ دوره، بدون فاکتور', shell('patient', 'course', body))


def p04b_wait():
    body = course_head('<span class="bp-badge bp-badge--navy">در حال انتخاب پزشک</span>', 2)
    body = body.replace('پزشک: %s' % DOC['name'], 'پزشک: هنوز مشخص نشده')
    body += ('<div class="bp-card">%s</div>'
             % now_card('clock', 'در حال انتخاب پزشک برای شما هستیم',
                        'شما بدون لینک پزشک وارد باشگاه شده‌اید. به‌زودی یک پزشک برایتان مشخص می‌شود و با پیامک خبر می‌دهیم؛ بعد از آن پرونده و پایش باز می‌شود.',
                        '<span class="bp-badge bp-badge--muted">پرداخت شد</span>'))
    page('p04b-wait-doctor', 'P-04b', 'دوره: منتظر تخصیص پزشک', 'فقط برای بیمار بدون لینک، بعد از پرداخت', shell('patient', 'course', body))


def yn(q, yes):
    return '<div class="bp-q"><p>%s</p><div class="bp-yn"><span%s>بله</span><span%s>خیر</span></div></div>' % (
        q, ' class="is-on"' if yes else '', '' if yes else ' class="is-on"')


def p05_history():
    body = ph('پروندهٔ اولیه', 'file-text', 'این اطلاعات را پزشک قبل از دیدن نمودار فشار شما می‌خواند. بعد از ثبت قابل ویرایش نیست.')
    body += '<div class="bp-card" style="margin-bottom:24px">%s</div>' % track(2)
    drugs = ''
    for n, a, f, t in (('لوزارتان', '۵۰ میلی‌گرم', 'روزی ۱ بار', 'صبح'), ('آتورواستاتین', '۲۰ میلی‌گرم', 'روزی ۱ بار', 'شب')):
        drugs += ('<div class="bp-drug" style="margin-bottom:12px"><div class="bp-in">%s</div><div class="bp-in">%s</div><div class="bp-in">%s %s</div><div class="bp-in">%s %s</div><span class="bp-trash">%s</span></div>'
                  % (n, a, f, ic('chevron-down'), t, ic('chevron-down'), ic('trash')))
    dis = ['بیماری قلبی', 'بیماری کلیوی', 'دیابت', 'چربی خون', 'سابقهٔ سکتهٔ مغزی', 'سایر بیماری‌ها']
    body += ('<div class="bp-sheet">'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title">اطلاعات فردی</h2></div>'
             '<div class="bp-fields" style="--n:4">'
             '<div class="bp-f"><label>سن</label><div class="bp-in" style="background:#fafafa">۵۴ سال <span class="bp-small">از تاریخ تولد</span></div></div>'
             '<div class="bp-f"><label>جنسیت</label><div class="bp-in" style="background:#fafafa">مرد</div></div>'
             '<div class="bp-f"><label>قد (سانتی‌متر)<span class="req">*</span></label><div class="bp-in">۱۷۵</div></div>'
             '<div class="bp-f"><label>وزن (کیلوگرم)<span class="req">*</span></label><div class="bp-in">۸۶ <span class="bp-small">شاخص تودهٔ بدن: ۲۸٫۱</span></div></div>'
             '</div></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title">سابقهٔ فشار خون</h2></div>'
             + yn('قبلاً تشخیص فشار خون بالا داشته‌اید؟', True)
             + '<div class="bp-q"><p>از چه زمانی؟</p><div class="bp-in" style="width:200px">۳ تا ۵ سال %s</div></div>' % ic('chevron-down')
             + yn('الان داروی فشار خون مصرف می‌کنید؟', True) + yn('تا حالا به خاطر فشار خون بستری شده‌اید؟', False)
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title">سوابق بیماری</h2><span class="bp-small">هر کدام را دارید انتخاب کنید</span></div>'
             + chips(dis, on=('دیابت', 'چربی خون'))
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title">داروهای مصرفی</h2></div>'
             '<div class="bp-drug bp-small" style="margin-bottom:8px"><span>نام دارو</span><span>مقدار</span><span>دفعات در روز</span><span>زمان مصرف</span><span></span></div>'
             + drugs + '<span class="bp-add">%s افزودن دارو</span></div>' % ic('plus')
             + '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۵</span><h2 class="bp-sec__title">وضعیت فعلی</h2></div>'
             '<label class="bp-field-label">اخیراً کدام را داشته‌اید؟</label>'
             + chips(['هیچ‌کدام', 'سردرد', 'سرگیجه', 'تپش قلب', 'تاری دید'], on=('سردرد',))
             + '<div class="bp-f" style="margin-top:20px"><label>علامت یا مشکل دیگری دارید؟</label><div class="bp-in is-empty">اختیاری</div></div></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۶</span><h2 class="bp-sec__title">توضیحات تکمیلی</h2></div>'
             '<div class="bp-in bp-in--area is-empty">هر نکته‌ای که فکر می‌کنید پزشک باید بداند…</div></div>'
             '<div class="bp-sticky"><span class="bp-small">بعد از ثبت، انتخاب زمان شروع پایش باز می‌شود.</span>'
             '<button class="mns-submit-btn" style="width:auto;min-width:220px">ثبت پرونده</button></div></div>')
    page('p05-history', 'P-05', 'پروندهٔ اولیهٔ بیمار', 'یک برگه با همهٔ بخش‌ها باز؛ ذخیره با دکمه', shell('patient', 'course', body))


def p06_start():
    days = '<div class="bp-chips">%s</div>' % ''.join('<span class="bp-chip%s">%s</span>' % (' is-on' if i == 1 else '', t) for i, t in enumerate(['امروز · سه‌شنبه', 'فردا · چهارشنبه', 'پس‌فردا · پنجشنبه']))
    hrs = ['۶:۰۰', '۶:۳۰', '۷:۰۰', '۷:۳۰', '۸:۰۰', '۸:۳۰', '۹:۰۰', '۹:۳۰', '۱۰:۰۰']
    hours = '<div class="bp-chips">%s</div>' % ''.join('<span class="bp-chip%s">%s</span>' % (' is-on' if h == '۸:۰۰' else '', h) for h in hrs)
    prev = ''
    for d, date in ((1, 'چهارشنبه ۱۴۰۵/۰۹/۱۲'), (2, 'پنجشنبه ۱۴۰۵/۰۹/۱۳')):
        prev += '<li class="bp-day">روز %s<span class="bp-small">%s</span></li>' % (fa(d), date)
        prev += ''.join('<li class="bp-slot" style="grid-template-columns:120px 1fr"><span class="bp-slot__time">نوبت %s</span><span>%s تا %s</span></li>'
                        % (fa(i + 1), t, t.replace(':۰۰', ':۳۰')) for i, t in enumerate(TIMES))
    left = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:6px">%s زمان شروع پایش</h2>'
            '<p class="bp-muted" style="margin-bottom:20px">نوبت اول در ساعتی است که انتخاب می‌کنید؛ سه نوبت بعد ۴، ۸ و ۱۴ ساعت بعد از آن است.</p>'
            '<label class="bp-field-label">روز شروع</label>%s<div class="bp-divider"></div>'
            '<label class="bp-field-label">ساعت نوبت اول <small>بین ۶ تا ۱۰ صبح</small></label>%s'
            '<div class="bp-note bp-note--info" style="margin-top:20px">%s سر هر نوبت پیامک یادآوری می‌گیرید. هر نوبت نیم ساعت باز است.</div>'
            '<div class="bp-actions" style="margin-top:20px"><button class="mns-submit-btn">شروع پایش از فردا ساعت ۸:۰۰</button></div></div>'
            % (ic('clock'), days, hours, ic('info')))
    right = '<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s برنامهٔ شما</h2><span class="bp-badge">۸ نوبت</span></div><ul class="bp-slots">%s</ul></div>' % (ic('calendar'), prev)
    body = course_head('<span class="bp-badge">آمادهٔ شروع پایش</span>', 3)
    body += '<div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 380px;align-items:start">%s%s</div>' % (left, right)
    page('p06-start', 'P-06', 'انتخاب زمان شروع پایش', 'بعد از ثبت پرونده', shell('patient', 'course', body))


def reading_form(title):
    arm = lambda side, color, s, d: (
        '<div class="bp-arm"><div class="bp-arm__head"><i style="background:%s"></i>فشار دست %s</div>'
        '<div class="bp-pair"><div class="bp-num"><label>بالا (سیستولیک)</label><input value="%s"%s></div><em>/</em>'
        '<div class="bp-num"><label>پایین (دیاستولیک)</label><input value="%s"%s></div></div></div>'
        % (color, side, s, ' class="is-filled"' if s else '', d, ' class="is-filled"' if d else ''))
    return ('<div class="bp-card"><div class="bp-card__head"><h2 class="bp-card__title">%s %s</h2>'
            '<span class="bp-badge bp-badge--navy">%s تا ۱۶:۳۰ باز است</span></div>'
            '<div class="bp-arms">%s%s<div class="bp-arm"><div class="bp-arm__head">%s ضربان قلب</div>'
            '<div class="bp-num"><label>در دقیقه</label><input value="۸۴" class="is-filled"></div></div></div>'
            '<div class="bp-grid bp-grid--2" style="margin-top:20px;gap:20px">'
            '<div><label class="bp-field-label">در چه حالتی فشار گرفتید؟ <small>چند انتخاب</small></label>%s</div>'
            '<div><label class="bp-field-label">علائم این نوبت <small>چند انتخاب</small></label>%s</div></div>'
            '<div style="margin-top:20px"><label class="bp-field-label">توضیحات <small>اختیاری</small></label><div class="bp-textarea">اگر نکته‌ای هست بنویسید…</div></div>'
            '<div class="bp-actions" style="margin-top:20px;justify-content:space-between"><span class="bp-small">%s بعد از ثبت، عدد قابل اصلاح نیست؛ قبل از ثبت دوباره نگاه کنید.</span>'
            '<button class="mns-submit-btn">ثبت این نوبت</button></div></div>'
            % (ic('arm-cuff'), title, ic('clock'), arm('راست', 'var(--bp-right)', '۱۴۹', '۹۵'), arm('چپ', 'var(--bp-left)', '۱۴۵', ''),
               ic('heart'), chips(STATES, on=('استراحت',)), chips(SYMPTOMS, on=('بدون علامت',), bad=('درد قفسه سینه یا تنگی نفس',)), ic('info')))


def p07_monitor():
    reads = READ[:6] + [(2, 2, None, None, None, '', ''), (2, 3, None, None, None, '', '')]
    body = course_head('<span class="bp-badge bp-badge--navy">پایش اولیه · روز ۲ از ۲</span>', 3)
    body += reading_form('نوبت سوم روز دوم · ساعت ۱۶:۰۰')
    charts = ('<div class="bp-card" style="margin-top:24px"><div class="bp-card__head"><h2 class="bp-card__title">%s نمودار فشار خون</h2><span class="bp-small">با هر ثبت به‌روز می‌شود</span></div>'
              '%s<div style="margin-top:12px">%s</div><div class="bp-divider"></div>'
              '<h2 class="bp-card__title" style="margin-bottom:6px">%s ضربان قلب</h2>%s</div>'
              % (ic('chart-trend'), chart_bp(reads, 836, 300, future_from=6), LEGEND_BP, ic('pulse-heart'), chart_hr(reads, 836, 190, future_from=6)))
    slots = ('<div class="bp-card bp-card--flush" style="margin-top:24px"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s نوبت‌ها</h2>'
             '<span class="bp-badge">۵ نوبت از ۸ ثبت شد</span></div>%s</div>' % (ic('list'), slot_rows(reads, now_i=6)))
    body += charts + slots
    page('p07-monitor', 'P-07', 'دوره: در حال پایش (ثبت نوبت)', 'فشار هر دو دست، ضربان، حالت و علائم؛ نمودار زنده', shell('patient', 'course', body))


def p08_ready():
    body = course_head('<span class="bp-badge bp-badge--ok">نسخهٔ پزشک آماده است</span>', 5)
    body += ('<div class="bp-card" style="margin-bottom:24px">%s</div>'
             % now_card('file-text', 'دکتر سعادت نسخهٔ شما را نوشت', 'کد پیگیری را در داروخانه بدهید و دارو را طبق دستور مصرف کنید. بعد از چند روز مصرف، پایش بعد از دارو را شروع کنید.',
                        '<span class="bp-btn bp-btn--primary">%s مشاهدهٔ نسخه</span>' % ic('file-text'), 'bp-now__ico--ok'))
    note = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s پیام پزشک</h2>'
            '<p style="margin:0;font-size:.9375rem;line-height:2.1">فشار شما در دو روز گذشته بیشتر نوبت‌ها بالای ۱۴۰ بوده. لوزارتان را از فردا صبح شروع کنید و قهوهٔ عصر را کم کنید. بعد از ۵ روز مصرف، دوباره فشارتان را ثبت کنید.</p>'
            '<div class="bp-divider"></div>%s</div>' % (ic('edit'), doc_chip('<span class="bp-small">۱۴۰۵/۰۹/۱۴ · ۱۸:۲۰</span>')))
    p2 = ''.join('<li class="bp-slot" style="grid-template-columns:90px 1fr"><span class="bp-slot__time">روز %s</span><span>%s نوبت</span></li>' % (fa(d), fa(n)) for d, n in ((1, 4), (2, 3), (3, 2), (4, 1)))
    phase2 = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:6px">%s پایش بعد از دارو</h2>'
              '<p class="bp-muted" style="margin-bottom:16px">هر وقت آماده بودید شروع کنید؛ ۴ روز با نوبت‌های کمتر در هر روز.</p>'
              '<ul class="bp-slots" style="border:1px solid var(--mns-border);border-radius:12px;margin-bottom:16px">%s</ul>'
              '<button class="mns-submit-btn">انتخاب زمان شروع</button></div>' % (ic('repeat'), p2))
    body += '<div class="bp-grid bp-grid--side">%s%s</div>' % (note, phase2)
    page('p08-rx-ready', 'P-08', 'دوره: نسخه آماده، شروع پایش بعد از دارو', 'بعد از تصمیم پزشک', shell('patient', 'course', body))


RX = [
    ('Losartan 50 mg', 'لوزارتان ۵۰ میلی‌گرم', '50 mg', 'خوراکی', 'روزی ۱ بار<small>صبح</small>', '۳ ماه<small>۹۰ عدد</small>', 'کنترل فشار خون'),
    ('Bisoprolol 5 mg', 'بیسوپرولول ۵ میلی‌گرم', '5 mg', 'خوراکی', 'روزی ۱ بار<small>صبح</small>', '۳ ماه<small>۹۰ عدد</small>', 'کنترل ضربان قلب و فشار خون'),
    ('Atorvastatin 20 mg', 'آتورواستاتین ۲۰ میلی‌گرم', '20 mg', 'خوراکی', 'روزی ۱ بار<small>شب</small>', '۳ ماه<small>۹۰ عدد</small>', 'ادامهٔ مصرف'),
]


def rx_sheet():
    rows = ''.join('<tr><td>%s</td><td class="drug"><b>%s</b><span>%s</span></td><td><bdi dir="ltr">%s</bdi></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>'
                   % (fa(i + 1), a, b, c, d, e, f, g) for i, (a, b, c, d, e, f, g) in enumerate(RX))
    return ('<div class="bp-rx"><div class="bp-rx__top"><div class="bp-rx__brand"><span class="bp-rx__logo">%s</span><div><b>مدیار</b><span>همراه سلامت شما</span></div></div>'
            '<div class="bp-rx__kind"><b>دستور دارویی پزشک</b><span class="bp-small">باشگاه فشار خون مدیار</span></div></div>'
            '<div class="bp-rx__meta"><div><span>شمارهٔ دستور</span><b dir="ltr">MDY-1405-10234</b></div><div><span>تاریخ</span><b>۱۴۰۵/۰۹/۱۴</b></div>'
            '<div><span>نوع ویزیت</span><b>ویزیت آنلاین</b></div><div><span>تخصص</span><b>قلب و عروق</b></div></div>'
            '<table><thead><tr><th>#</th><th>نام دارو</th><th>دوز</th><th>طریقهٔ مصرف</th><th>دفعات مصرف</th><th>مدت مصرف</th><th>توضیحات</th></tr></thead><tbody>%s</tbody></table>'
            '<div class="bp-rx__foot"><div class="bp-rx__box"><h3>%s نکات مهم</h3><ul>'
            '<li>داروها را دقیقاً طبق دستور و در ساعت‌های مشخص مصرف کنید.</li><li>بدون مشورت پزشک هیچ دارویی را قطع نکنید و دوز را تغییر ندهید.</li>'
            '<li>در صورت درد قفسهٔ سینه، تنگی نفس شدید یا سرگیجهٔ شدید با ۱۱۵ تماس بگیرید.</li><li>در مراجعهٔ بعدی فهرست کامل داروهایتان را همراه داشته باشید.</li></ul></div>'
            '<div class="bp-rx__box"><h3>%s کد پیگیری نسخه در داروخانه</h3><div class="bp-rx__code">۴۸۲۷۳</div>'
            '<div class="bp-between bp-small"><span>این کد را پزشک در سامانهٔ بیمه صادر کرده است.</span><span>اعتبار تا ۱۴۰۵/۱۲/۱۴</span></div></div></div>'
            '<div class="bp-rx__sign"><span>این برگه خلاصهٔ دستور پزشک است؛ نسخهٔ رسمی با کد پیگیری در داروخانه دریافت می‌شود.</span>'
            '<div class="bp-stamp">%s<br>%s</div></div></div>'
            % (ic('plus'), rows, ic('info'), ic('pill'), DOC['name'], DOC['spec']))


def p09_rx():
    body = ph('دستور دارویی پزشک', 'rx', '', actions='<span class="bp-btn">%s دانلود PDF</span>' % ic('download'), back='بازگشت به دوره')
    body += rx_sheet()
    page('p09-rx', 'P-09', 'نسخه (دستور دارویی) در پنل بیمار', 'طبق طرح کارفرما؛ همین طرح خروجی PDF است', shell('patient', 'course', body))


def p10_courses():
    rows = [
        ('دورهٔ شمارهٔ ۳', 'شروع ۱۴۰۵/۰۹/۱۲ · ' + DOC['name'], '<span class="bp-badge bp-badge--ok">نسخه آماده است</span>', 'activity', True),
        ('دورهٔ شمارهٔ ۲', '۱۴۰۵/۰۶/۰۲ تا ۱۴۰۵/۰۶/۱۸ · ' + DOC['name'], '<span class="bp-badge bp-badge--muted">پایان · فشار کنترل شد</span>', 'check-circle', False),
        ('دورهٔ شمارهٔ ۱', '۱۴۰۵/۰۲/۱۰ تا ۱۴۰۵/۰۲/۲۹ · دکتر سارا محمدی', '<span class="bp-badge bp-badge--muted">پایان · نیاز به مراجعهٔ حضوری</span>', 'check-circle', False),
    ]
    lis = ''.join('<li class="bp-li"><span class="bp-li__ico"%s>%s</span><div><b>%s</b><span class="s">%s</span></div>%s<span class="go">%s</span></li>'
                  % (' style="background:rgba(17,75,95,.08);color:var(--mns-navy)"' if cur else '', ic(icn), t, s, b, ic('chevron')) for t, s, b, icn, cur in rows)
    body = ph('دوره‌های من', 'list', 'همهٔ دوره‌های پایش شما، از جدید به قدیم.', actions='<span class="bp-btn bp-btn--primary">%s شروع دورهٔ جدید</span>' % ic('plus'))
    body += '<div class="bp-card bp-card--flush"><ul class="bp-list">%s</ul></div>' % lis
    body += ('<div class="bp-card" style="margin-top:24px">'
             '<h2 class="bp-card__title" style="margin-bottom:12px">%s شروع دورهٔ جدید</h2>'
             '<p class="bp-muted" style="margin-bottom:16px">دورهٔ جدید از اول طی می‌شود: پرداخت، پرونده، پایش و نسخه. پزشک را انتخاب کنید:</p>'
             '<div class="bp-choices" style="grid-template-columns:1fr 1fr"><div class="bp-choice is-on"><span class="bp-choice__ico">%s</span><div><b>با همان پزشک قبلی</b><span>%s</span></div><span class="bp-radio"></span></div>'
             '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>پزشک را مدیار انتخاب کند</b><span>بر اساس شهر و نوبت‌های خالی پزشک‌ها</span></div><span class="bp-radio"></span></div></div>'
             '<p class="bp-small" style="margin:12px 0 0">اگر پزشک دیگری لینک معرفی برایتان فرستاده، از همان لینک وارد شوید.</p></div>'
             % (ic('plus'), ic('user-check'), DOC['name'], ic('users')))
    page('p10-courses', 'P-10', 'دوره‌های من', 'فهرست دوره‌ها و شروع دورهٔ جدید (گزینهٔ همان پزشک)', shell('patient', 'courses', body))


def p11_course():
    body = ph('دورهٔ شمارهٔ ۲', 'activity', '۱۴۰۵/۰۶/۰۲ تا ۱۴۰۵/۰۶/۱۸', back='دوره‌های من', badge='<span class="bp-badge bp-badge--ok">پایان · فشار کنترل شد</span>')
    body += ('<div class="bp-facts" style="--n:4;background:#fff;margin-bottom:24px"><div><span>پزشک</span><b>%s</b></div><div><span>نتیجهٔ دوره</span><b>فشار کنترل شد</b></div>'
             '<div><span>نوبت‌های ثبت‌شده</span><b>۱۷ <small>از ۱۸</small></b></div><div><span>نسخه</span><b><a href="#" style="color:var(--mns-primary)">مشاهده</a></b></div></div>' % DOC['name'])
    seg = '<div class="bp-chips" style="margin-bottom:16px"><span class="bp-chip is-on">پایش اولیه</span><span class="bp-chip">بعد از دارو</span></div>'
    avg = ('<div class="bp-stats" style="--n:4;margin-bottom:18px">%s%s%s%s</div>'
           % (stat('میانگین صبح', bp(147, 93), 'هر دو دست'), stat('میانگین شب', bp(143, 90), 'هر دو دست'), stat('بیشترین', bp(151, 96), 'روز ۱ · ۱۶:۰۰'), stat('بالای مرز ۱۴۰/۹۰', '۷ نوبت از ۷', 'نوبت‌های ثبت‌شده')))
    charts = ('<div class="bp-card" style="margin-bottom:24px"><div class="bp-card__head"><h2 class="bp-card__title">%s نمودار و میانگین‌ها</h2>%s</div>%s%s<div style="margin-top:12px">%s</div></div>'
              % (ic('activity'), '', seg + avg, chart_bp(READ), LEGEND_BP))
    rate = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:6px">%s به پزشک این دوره امتیاز دهید</h2>'
            '<p class="bp-muted" style="margin-bottom:8px">امتیاز شما بدون نام به پزشک نشان داده می‌شود.</p>' % ic('star'))
    for t, s, v in (('سرعت پاسخ', 'از پایان پایش تا نوشتن نسخه', 4), ('وضوح توضیحات', 'دستور مصرف و پیام پزشک', 5), ('رضایت از روند درمان', 'نتیجهٔ کلی این دوره', 4)):
        st = ''.join('<span class="%s">%s</span>' % ('on' if i < v else '', ic('star')) for i in range(5))
        rate += '<div class="bp-rate"><div><b>%s</b><span>%s</span></div><span class="bp-stars">%s</span></div>' % (t, s, st)
    rate += ('<div class="bp-textarea" style="margin-top:12px">نظر شما (اختیاری)…</div>'
             '<div class="bp-actions" style="margin-top:14px"><button class="mns-submit-btn" style="width:auto;min-width:200px">ثبت امتیاز</button></div></div>')
    body += charts + rate
    page('p11-course-detail', 'P-11', 'جزئیات یک دورهٔ قبلی + امتیاز به پزشک', '', shell('patient', 'courses', body))


def p12_dash():
    body = ph('سلام، علی احمدی', 'home', 'وضعیت دورهٔ فعلی و نوبت بعدی شما.')
    body += ('<div class="bp-card" style="margin-bottom:24px">%s<div class="bp-divider"></div>%s</div>'
             % (now_card('clock', 'نوبت بعدی: امروز ساعت ۱۶:۰۰', 'پایش اولیه · روز ۲ از ۲ · ۵ نوبت از ۸ ثبت شده است. سر ساعت پیامک یادآوری می‌گیرید.',
                         '<span class="bp-btn bp-btn--primary">رفتن به دوره</span>'), track(3)))
    last = ('<div class="bp-card"><div class="bp-card__head"><h2 class="bp-card__title">%s آخرین ثبت‌ها</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همهٔ نوبت‌ها</a></div>'
            '<div class="bp-stats" style="--n:3">%s%s%s</div></div>'
            % (ic('activity'), stat('دست راست', bp(140, 89), 'امروز ۱۲:۰۰'), stat('دست چپ', bp(137, 86), 'امروز ۱۲:۰۰'), stat('ضربان', '۸۰', 'در دقیقه')))
    doc = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:16px">%s پزشک این دوره</h2>%s'
           '<div class="bp-divider"></div><div class="bp-between"><div><b style="font-size:.875rem">پرستار هماهنگ‌کننده</b><div class="bp-small">مریم کریمی</div></div>'
           '<span class="bp-btn bp-btn--sm">%s تماس</span></div></div>' % (ic('user-check'), doc_chip(), ic('phone')))
    hist = ('<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s دوره‌های قبلی</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همه</a></div><ul class="bp-list">'
            '<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>دورهٔ شمارهٔ ۲</b><span class="s">شهریور ۱۴۰۵ · فشار کنترل شد</span></div><span></span><span class="go">%s</span></li>'
            '<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>دورهٔ شمارهٔ ۱</b><span class="s">اردیبهشت ۱۴۰۵ · نیاز به مراجعهٔ حضوری</span></div><span></span><span class="go">%s</span></li></ul></div>'
            % (ic('list'), ic('check-circle'), ic('chevron'), ic('check-circle'), ic('chevron')))
    body += '<div class="bp-grid bp-grid--side">%s%s</div>' % ('<div class="bp-stack">%s%s</div>' % (last, hist), doc)
    page('p12-dashboard', 'P-12', 'داشبورد بیمار', '', shell('patient', 'dashboard', body))


# ================================================================== revision 2 (owner feedback 2026-12-01):
# real nursing fields/selects/datepicker, rules on their own page, nursing payment card, no link hint while waiting.
def p03_signup():
    body = ph('عضویت در باشگاه فشار خون', 'user-plus', 'مشخصات خود را یک بار وارد کنید. بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.')
    body += ('<div class="bp-sheet mns-na">'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title">مشخصات فردی</h2></div>'
             + row(fld('نام', 'علی'), fld('نام خانوادگی', 'احمدی'), fld('کد ملی', '۰۰۱۲۳۴۵۶۷۸', 'id-card', ltr=True), cols=3)
             + row(fld('تاریخ تولد', '۱۳۵۱/۰۴/۲۰', 'calendar'), radios('جنسیت', ['زن', 'مرد'], 'مرد'), fld('شماره موبایل', PAT['phone'], 'phone', req=False, dis=True, ltr=True), cols=3)
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title">بیمه</h2></div>'
             + row(fld('بیمهٔ پایه', 'تأمین اجتماعی', 'shield', sel=True), fld('شمارهٔ بیمه', '', 'file', req=False, ph='اختیاری', ltr=True), fld('بیمهٔ تکمیلی', '', 'shield', req=False, sel=True), cols=3)
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title">پزشک شما</h2></div>%s'
             '<p class="bp-small" style="margin:12px 0 0">این پزشک از لینک معرفی مشخص شده و در طول دوره عوض نمی‌شود.</p></div>'
             '<div class="bp-sec"><div class="mns-na__check mns-na__rules" style="display:flex;align-items:center;gap:10px">'
             '<input type="checkbox" checked style="width:20px;height:20px;accent-color:var(--mns-primary);margin:0">'
             '<span style="font-size:.875rem"><a href="#" style="color:var(--mns-primary);font-weight:600">قوانین و رضایت‌نامه</a> پایش فشار خون و اشتراک اطلاعات پزشکی با پزشکم را می‌پذیرم.</span></div></div>'
             '<div class="bp-sticky"><span class="bp-small">بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.</span>'
             '<button class="mns-submit-btn" style="width:auto;min-width:240px">ثبت و رفتن به پرداخت</button></div>'
             '</div>') % doc_chip()
    page('p03-signup', 'P-03', 'عضویت بیمار در باشگاه', 'فیلدها، کشوها و تاریخ‌نما همان پرستاری؛ قوانین در صفحهٔ جدا', shell('patient', 'course', body))


def p03b_rules():
    secs = [
        ('۱', 'ماهیت خدمت', ['این سامانه برای پایش فشار خون در خانه و ارسال نتیجه به پزشک شماست و پایش اورژانسی یا لحظه‌ای نیست.',
                            'در صورت درد قفسهٔ سینه، تنگی نفس شدید یا علائم شدید دیگر با ۱۱۵ تماس بگیرید.']),
        ('۲', 'اطلاعات پزشکی و حریم خصوصی', ['اطلاعات پرونده و نوبت‌های شما فقط برای پزشک همان دوره و مدیر مدیار نمایش داده می‌شود.',
                                            'با پذیرش این رضایت‌نامه، اجازه می‌دهید این اطلاعات با پزشک دوره به اشتراک گذاشته شود.']),
        ('۳', 'پرداخت و لغو', ['هزینهٔ دوره قبل از شروع پایش پرداخت می‌شود.', 'بعد از شروع پایش، دوره قابل لغو نیست.']),
        ('۴', 'ثبت درست اعداد', ['اعداد را همان‌طور که دستگاه نشان می‌دهد وارد کنید؛ نوبت ثبت‌شده قابل اصلاح نیست.']),
    ]
    sec_html = ''
    for no, title, clauses in secs:
        sec_html += '<section class="mns-rules__sec"><h2><span class="mns-rules__num">%s</span>%s</h2>' % (no, title)
        for j, c in enumerate(clauses):
            sec_html += '<div class="mns-rules__clause"><span class="mns-rules__no">%sـ%s</span><div class="mns-rules__text"><p>%s</p></div></div>' % (no, fa(j + 1), c)
        sec_html += '</section>'
    body = (site() + '<link rel="stylesheet" href="%swp-content/plugins/medyar-nursing-services/assets/css/nurse-rules.css">'
            '<div class="mns-rules" dir="rtl" style="margin-top:32px"><header class="mns-rules__hero"><p class="mns-rules__eyebrow">باشگاه فشار خون مدیار</p>'
            '<h1 class="mns-rules__title">قوانین و رضایت‌نامهٔ پایش فشار خون</h1><p class="mns-rules__subtitle">شرایط استفاده، اشتراک اطلاعات پزشکی و پرداخت</p>'
            '<div class="mns-rules__intro"><strong>بیمار گرامی،</strong><p>پیش از عضویت این متن را بخوانید. متن نهایی را کارفرما می‌دهد؛ ساختار صفحه همان منشور پرستاران است.</p></div>'
            '<button type="button" class="mns-rules__print">%s دریافت نسخهٔ کامل (چاپ یا PDF)</button></header>'
            '<div class="mns-rules__body">%s</div></div>') % (R, ic('download'), sec_html)
    page('p03b-rules', 'P-03b', 'صفحهٔ قوانین و رضایت‌نامه', 'صفحهٔ جدا، مثل منشور پرستاران (nurse-rules.css)', body)


def p04_pay():
    pay = ('<div class="mns-invd"><section class="mns-invd__card mns-invd__pay"><h2 class="mns-invd__card-title"><span class="mns-invd__card-icon is-warn">%s</span>پرداخت هزینهٔ دوره</h2>'
           '<div class="bp-between" style="margin:4px 0 14px"><span class="bp-small">مبلغ دوره</span><b style="font-size:1.25rem;color:var(--mns-heading)">%s <small class="bp-small">تومان</small></b></div>'
           '<div class="mns-invd__wallet"><label class="mns-invd__wallet-pick"><span class="mns-invd__wallet-text"><strong>پرداخت از کیف پول</strong><small>موجودی: %s تومان</small></span>'
           '<input type="checkbox" class="mns-invd__switch" role="switch"></label></div>'
           '<button type="button" class="mns-obtn mns-obtn--primary mns-invd__paybtn">%s<span>پرداخت آنلاین %s تومان</span></button>'
           '<p class="mns-invd__gateway">پرداخت از طریق درگاه زرین‌پال انجام می‌شود. با روشن کردن کیف پول، مبلغ از موجودی کم می‌شود.</p></section></div>'
           % (ic('card'), money(PRICE), money(2350000), ic('card'), money(PRICE)))
    inc = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s این دوره شامل</h2>'
           '<ul class="bp-steps4">'
           '<li><i>%s</i><div><b>دو روز پایش اولیه</b><span>روزی ۴ نوبت، با پیامک یادآوری</span></div></li>'
           '<li><i>%s</i><div><b>بررسی و نسخهٔ پزشک</b><span>%s</span></div></li>'
           '<li><i>%s</i><div><b>پایش بعد از دارو</b><span>۴ روز، ۱۰ نوبت</span></div></li>'
           '<li><i>%s</i><div><b>پیگیری مدیار</b><span>بررسی نتیجهٔ دارو و ثبت نتیجهٔ دوره</span></div></li></ul>'
           '<p class="bp-small" style="margin:12px 0 0">بعد از پرداخت، پرونده و پایش باز می‌شود. دوره بعد از شروع پایش قابل لغو نیست.</p></div>'
           % (ic('check-circle'), ic('activity'), ic('file-text'), DOC['name'], ic('repeat'), ic('phone')))
    body = course_head('<span class="bp-badge bp-badge--warn">در انتظار پرداخت</span>', 1)
    body += '<div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 380px;align-items:start">%s%s</div>' % (inc, pay)
    page('p04-pay', 'P-04', 'دوره: در انتظار پرداخت', 'همان کارت پرداخت فاکتور پرستاری (کیف پول + درگاه)، بدون فاکتور', shell('patient', 'course', body))


def p04b_wait():
    body = course_head('<span class="bp-badge bp-badge--navy">در حال انتخاب پزشک</span>', 2)
    body = body.replace('پزشک: %s' % DOC['name'], 'پزشک: هنوز مشخص نشده')
    body += ('<div class="bp-card">%s</div>'
             % now_card('clock', 'در حال انتخاب پزشک برای شما هستیم',
                        'پرداخت شما ثبت شد. به‌زودی یک پزشک برایتان مشخص می‌شود و با پیامک خبر می‌دهیم؛ بعد از آن پرونده و پایش باز می‌شود.',
                        '<span class="bp-badge bp-badge--ok">%s پرداخت شد</span>' % ic('check')))
    page('p04b-wait-doctor', 'P-04b', 'دوره: منتظر تخصیص پزشک', 'بیمار بدون لینک، بعد از پرداخت', shell('patient', 'course', body))


def p05_history():
    body = ph('پروندهٔ اولیه', 'file-text', 'این اطلاعات را پزشک قبل از دیدن نمودار فشار شما می‌خواند. بعد از ثبت قابل ویرایش نیست.')
    body += '<div class="bp-card" style="margin-bottom:24px">%s</div>' % track(2)
    drug = lambda n, a, f, t: ('<div class="mns-na__row" style="grid-template-columns:2fr 1fr 1fr 1fr 40px;align-items:end">%s%s%s%s<span class="bp-trash" style="margin-bottom:5px">%s</span></div>'
                               % (fld('نام دارو', n, 'pill'), fld('مقدار', a, 'droplet' if 'droplet' in ICONS else 'pill'), fld('دفعات در روز', f, 'repeat', sel=True), fld('زمان مصرف', t, 'clock', sel=True), ic('trash')))
    dis = ['بیماری قلبی', 'بیماری کلیوی', 'دیابت', 'چربی خون', 'سابقهٔ سکتهٔ مغزی', 'سایر بیماری‌ها']
    q = lambda t, on: '<div class="bp-q"><p>%s</p><div style="width:220px">%s</div></div>' % (t, radios('', ['بله', 'خیر'], on, req=False).replace('<span class="mns-field-block__label"></span>', ''))
    body += ('<div class="bp-sheet mns-na">'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title">اطلاعات فردی</h2></div>'
             + row(fld('سن', '۵۴ سال (از تاریخ تولد)', 'calendar', req=False, dis=True), fld('جنسیت', 'مرد', 'user', req=False, dis=True), fld('قد (سانتی‌متر)', '۱۷۵', 'activity'), fld('وزن (کیلوگرم)', '۸۶', 'activity'), cols=4)
             + '<p class="bp-small" style="margin:0">شاخص تودهٔ بدن: ۲۸٫۱ (خودکار حساب می‌شود)</p></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title">سابقهٔ فشار خون</h2></div>'
             + q('قبلاً تشخیص فشار خون بالا داشته‌اید؟', 'بله')
             + '<div class="bp-q"><p>از چه زمانی؟</p><div style="width:220px">%s</div></div>' % fld('', '۳ تا ۵ سال', 'clock', req=False, sel=True).replace('<span class="mns-field-block__label"></span>', '')
             + q('الان داروی فشار خون مصرف می‌کنید؟', 'بله') + q('تا حالا به خاطر فشار خون بستری شده‌اید؟', 'خیر')
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title">سوابق بیماری</h2><span class="bp-small">هر کدام را دارید انتخاب کنید</span></div>'
             + chips(dis, on=('دیابت', 'چربی خون')) + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title">داروهای مصرفی</h2></div>'
             + drug('لوزارتان', '۵۰ میلی‌گرم', 'روزی ۱ بار', 'صبح') + drug('آتورواستاتین', '۲۰ میلی‌گرم', 'روزی ۱ بار', 'شب')
             + '<span class="bp-add">%s افزودن دارو</span></div>' % ic('plus')
             + '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۵</span><h2 class="bp-sec__title">وضعیت فعلی</h2></div>'
             '<label class="bp-field-label">اخیراً کدام را داشته‌اید؟</label>'
             + chips(['هیچ‌کدام', 'سردرد', 'سرگیجه', 'تپش قلب', 'تاری دید'], on=('سردرد',))
             + '<div style="margin-top:20px">%s</div></div>' % fld('علامت یا مشکل دیگری دارید؟', '', 'info', req=False, ph='اختیاری')
             + '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۶</span><h2 class="bp-sec__title">توضیحات تکمیلی</h2></div>'
             + area('هر نکته‌ای که پزشک باید بداند', 'مثلاً داروهایی که قبلاً اثر نکرده یا عارضه داشته…') + '</div>'
             '<div class="bp-sticky"><span class="bp-small">بعد از ثبت، انتخاب زمان شروع پایش باز می‌شود.</span>'
             '<button class="mns-submit-btn" style="width:auto;min-width:220px">ثبت پرونده</button></div></div>')
    page('p05-history', 'P-05', 'پروندهٔ اولیهٔ بیمار', 'فیلدها و کشوهای پرستاری؛ یک برگه، ذخیره با دکمه', shell('patient', 'course', body))


def p06_start():
    prev = ''
    for d, date in ((1, 'چهارشنبه ۱۴۰۵/۰۹/۱۲'), (2, 'پنجشنبه ۱۴۰۵/۰۹/۱۳')):
        prev += '<li class="bp-day">روز %s<span class="bp-small">%s</span></li>' % (fa(d), date)
        prev += ''.join('<li class="bp-slot" style="grid-template-columns:120px 1fr"><span class="bp-slot__time">نوبت %s</span><span>%s تا %s</span></li>'
                        % (fa(i + 1), t, t.replace(':۰۰', ':۳۰')) for i, t in enumerate(TIMES))
    left = ('<div class="bp-card mns-na"><h2 class="bp-card__title" style="margin-bottom:6px">%s زمان شروع پایش</h2>'
            '<p class="bp-muted" style="margin-bottom:20px">نوبت اول در ساعتی است که انتخاب می‌کنید؛ سه نوبت بعد ۴، ۸ و ۱۴ ساعت بعد از آن است.</p>'
            '%s<div class="bp-note bp-note--info" style="margin-top:8px">%s سر هر نوبت پیامک یادآوری می‌گیرید. هر نوبت نیم ساعت باز است.</div>'
            '<div class="bp-actions" style="margin-top:20px"><button class="mns-submit-btn">شروع پایش</button></div></div>'
            % (ic('clock'), row(fld('روز شروع', '۱۴۰۵/۰۹/۱۲ · چهارشنبه', 'calendar'), fld('ساعت نوبت اول (۶ تا ۱۰ صبح)', '۸:۰۰', 'clock', sel=True)), ic('info')))
    right = '<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s برنامهٔ شما</h2><span class="bp-badge">۸ نوبت</span></div><ul class="bp-slots">%s</ul></div>' % (ic('calendar'), prev)
    body = course_head('<span class="bp-badge">آمادهٔ شروع پایش</span>', 3)
    body += '<div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 380px;align-items:start">%s%s</div>' % (left, right)
    page('p06-start', 'P-06', 'انتخاب زمان شروع پایش', 'تاریخ‌نمای شمسی و کشوی ساعت همان پرستاری', shell('patient', 'course', body))


def reading_form(title):
    arm = lambda side, color, s, d: (
        '<div class="bp-arm"><div class="bp-arm__head"><i style="background:%s"></i>فشار دست %s</div>%s</div>'
        % (color, side, row(fld('بالا (سیستولیک)', s, 'activity', ph='مثلاً ۱۲۰', ltr=True, req=False), fld('پایین (دیاستولیک)', d, 'activity', ph='مثلاً ۸۰', ltr=True, req=False))))
    return ('<div class="bp-card mns-na"><div class="bp-card__head"><h2 class="bp-card__title">%s %s</h2>'
            '<span class="bp-badge bp-badge--navy">%s تا ۱۶:۳۰ باز است</span></div>'
            '<div class="bp-arms">%s%s<div class="bp-arm"><div class="bp-arm__head">%s ضربان قلب</div>%s</div></div>'
            '<div class="bp-grid bp-grid--2" style="margin-top:20px;gap:20px">'
            '<div><label class="bp-field-label">در چه حالتی فشار گرفتید؟ <small>چند انتخاب</small></label>%s</div>'
            '<div><label class="bp-field-label">علائم این نوبت <small>چند انتخاب</small></label>%s</div></div>'
            '<div style="margin-top:20px">%s</div>'
            '<div class="bp-actions" style="margin-top:20px;justify-content:space-between"><span class="bp-small">%s بعد از ثبت، عدد قابل اصلاح نیست؛ قبل از ثبت دوباره نگاه کنید.</span>'
            '<button class="mns-submit-btn">ثبت این نوبت</button></div></div>'
            % (ic('arm-cuff'), title, ic('clock'), arm('راست', 'var(--bp-right)', '۱۴۹', '۹۵'), arm('چپ', 'var(--bp-left)', '۱۴۵', ''),
               ic('heart'), fld('در دقیقه', '۸۴', 'heart', ltr=True, req=False), chips(STATES, on=('استراحت',)),
               chips(SYMPTOMS, on=('بدون علامت',), bad=('درد قفسه سینه یا تنگی نفس',)), area('توضیحات', 'اگر نکته‌ای هست بنویسید…'), ic('info')))


# ================================================================== DOCTOR
PATS = [
    ('علی احمدی', '۵۴ سال · مرد', 'آماده بررسی شما', 'navy', 'پایش اولیه تمام شد · ۷ نوبت از ۸', 'امروز ۲۲:۳۰'),
    ('زهرا موسوی', '۶۱ سال · زن', 'آماده بررسی شما', 'navy', 'پایش بعد از دارو تمام شد · ۱۰ نوبت از ۱۰', 'دیروز'),
    ('رضا کریمی', '۴۷ سال · مرد', 'در حال پایش اولیه', '', 'روز ۱ از ۲ · ۳ نوبت ثبت شد', '۱۴۰۵/۰۹/۱۱'),
    ('مریم حسینی', '۵۸ سال · زن', 'در حال پایش بعد از دارو', '', 'روز ۲ از ۴ · ۶ نوبت ثبت شد', '۱۴۰۵/۰۹/۰۲'),
    ('حسن رحیمی', '۶۶ سال · مرد', 'در انتظار پرداخت', 'warn', 'با لینک شما ثبت‌نام کرد', '۱۴۰۵/۰۹/۱۳'),
    ('فاطمه صادقی', '۵۲ سال · زن', 'پایان دوره', 'muted', 'فشار کنترل شد', '۱۴۰۵/۰۸/۲۰'),
]


def doc_badge(text, tone):
    return '<span class="bp-badge%s">%s</span>' % ((' bp-badge--' + tone) if tone else '', text)


def d01_signup():
    files = ''.join('<div class="mns-na__file-wrap"><label class="mns-na__file%s"><span class="mns-na__file-ico">%s</span><span class="mns-na__file-text"><b>%s<span class="mns-req">*</span></b><small>%s</small></span>'
                    '<span class="mns-na__file-btn">انتخاب فایل</span></label></div>' % (' is-filled' if f else '', ic(i), t, f or 'فایلی انتخاب نشده')
                    for t, i, f in (('کارت ملی', 'id-card', 'national-card.jpg'), ('کارت نظام پزشکی', 'license', 'mc-card.pdf'), ('پروانهٔ مطب', 'file-text', ''), ('تصویر مهر و امضا', 'edit', '')))
    form = ('<div class="arp-submit-card arp-submit-card--form"><div class="arp-submit-card__head"><h2 class="arp-submit-card__title">اطلاعات و مدارک</h2></div>'
            '<div class="mns-na__panel">'
            + row(fld('نام', 'مهدی'), fld('نام خانوادگی', 'سعادت'))
            + row(fld('شماره موبایل', '۰۹۱۲ ۸۷۶ ۵۴۳۲', 'phone', req=False, dis=True, ltr=True), fld('کد ملی', '۰۰۷۶۵۴۳۲۱۰', 'id-card', ltr=True))
            + row(fld('شمارهٔ نظام پزشکی', '۱۲۳۴۵۶', 'license', ltr=True), fld('تخصص', 'قلب و عروق', 'cap', sel=True))
            + row(fld('استان', 'تهران', 'map-pin', sel=True), fld('شهر', 'تهران', 'map-pin', sel=True, menu=['ته', 'تهران', 'تهران‌سر', 'شهر جدید تهران']))
            + '<div style="height:150px"></div>'
            + fld('آدرس مطب', 'خیابان ولیعصر، …', 'building', req=False)
            + '<div class="mns-na__files" style="margin-top:12px"><p class="mns-na__subhead">مدارک <span>JPG، PNG، WEBP یا PDF؛ فقط برای بررسی مدیار استفاده می‌شود</span></p>%s</div>' % files
            + '<div class="mns-na__check mns-na__rules" style="display:flex;align-items:center;gap:10px;margin:16px 0"><input type="checkbox" checked style="width:20px;height:20px;accent-color:var(--mns-primary);margin:0">'
            '<span style="font-size:.875rem"><a href="#" style="color:var(--mns-primary);font-weight:600">قوانین همکاری پزشکان</a> با باشگاه فشار خون مدیار را می‌پذیرم.</span></div>'
            '<button class="arp-submit-btn mns-submit-btn">ثبت درخواست</button></div></div>')
    side = ('<div class="arp-submit-card"><h2 class="bp-card__title" style="margin-bottom:8px">%s بعد از ثبت درخواست</h2><ol class="bp-steps4">'
            '<li><i>۱</i><div><b>بررسی مدارک</b><span>هویت و صلاحیت حرفه‌ای شما بررسی می‌شود</span></div></li>'
            '<li><i>۲</i><div><b>پیامک نتیجه</b><span>تأیید یا دلیل رد درخواست برایتان پیامک می‌شود</span></div></li>'
            '<li><i>۳</i><div><b>لینک اختصاصی</b><span>در پنل، لینک معرفی بیمار برایتان فعال می‌شود</span></div></li></ol></div>' % ic('info'))
    body = site() + ('<div class="bp-public"><section class="arp-submit arp-signup mns-na" dir="rtl">'
                     '<header class="arp-refs__head"><div class="arp-refs__intro"><h1 class="arp-refs__title"><span class="arp-refs__title-icon">%s</span>'
                     '<span class="arp-refs__title-text">عضویت پزشک در باشگاه فشار خون</span></h1>'
                     '<p class="arp-refs__lead">اطلاعات و مدارک خود را وارد کنید. بعد از تأیید، لینک اختصاصی معرفی بیمار برایتان فعال می‌شود.</p></div></header>'
                     '<div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 340px;align-items:start">%s%s</div></section></div>') % (ic('id-card'), form, side)
    page('d01-signup', 'D-01', 'عضویت پزشک', 'همان فرم درخواست پنل پرستار (حساب کاربری → «ورود به باشگاه» → «پزشک هستم»)', body)


def d02_pending():
    body = site() + ('<div class="bp-public" style="width:min(760px,calc(100%% - 32px))"><section class="arp-submit arp-signup mns-na" dir="rtl">'
                     '<header class="arp-refs__head"><div class="arp-refs__intro"><h1 class="arp-refs__title"><span class="arp-refs__title-icon">%s</span>'
                     '<span class="arp-refs__title-text">درخواست شما ثبت شد</span></h1>'
                     '<p class="arp-refs__lead">اطلاعات و مدارک شما برای احراز هویت و تأیید صلاحیت حرفه‌ای بررسی خواهد شد. پس از تأیید، لینک اختصاصی معرفی بیماران برای شما فعال می‌شود و می‌توانید بیماران خود را به باشگاه فشار خون مدیار معرفی کنید.</p></div></header>'
                     '<div class="arp-notice" role="status">نتیجه با پیامک اطلاع داده می‌شود. نیازی به ارسال دوبارهٔ درخواست نیست.</div></section></div>') % ic('clock')
    page('d02-pending', 'D-02', 'درخواست پزشک در صف بررسی', 'متن کارفرما', body)


def accept_switch(on=True):
    return ('<div class="mns-ndash"><button type="button" class="mns-ndash__accept%s" role="switch"><span class="mns-ndash__accept-text">'
            '<span class="mns-ndash__accept-label">پذیرش بیمار جدید</span><span class="mns-ndash__accept-state">%s</span></span>'
            '<span class="mns-ndash__switch"></span></button></div>' % (' is-on' if on else '', 'در دسترس هستم' if on else 'بیمار جدید نمی‌گیرم'))


def link_box(stacked=False):
    if stacked:
        return ('<div style="border:1px solid var(--mns-border);border-radius:12px;padding:12px 14px;text-align:center;margin-bottom:10px">'
                '<bdi dir="ltr" style="font-weight:700;color:var(--mns-heading)">medyarco.com/bp/DR-7KQ2M</bdi></div>'
                '<span class="bp-btn bp-btn--primary" style="width:100%%">%s کپی لینک</span>' % ic('copy'))
    return ('<div class="bp-between" style="border:1px solid var(--mns-border);border-radius:12px;padding:6px 6px 6px 14px;gap:10px">'
            '<bdi dir="ltr" style="font-weight:700;color:var(--mns-heading);padding-inline-start:10px">medyarco.com/bp/DR-7KQ2M</bdi>'
            '<span class="bp-btn bp-btn--sm bp-btn--primary">%s کپی لینک</span></div>' % ic('copy'))


def d03_dash():
    body = ph('سلام، دکتر سعادت', 'home', 'بیمارانی که منتظر بررسی شما هستند و وضعیت بقیهٔ بیماران.')
    kpis = '<div class="bp-stats" style="--n:4;margin-bottom:24px">%s%s%s%s</div>' % (
        stat('آماده بررسی شما', '۲', 'بیمار'), stat('در حال پایش', '۲', 'بیمار'), stat('در انتظار پرداخت', '۱', 'بیمار'), stat('دوره‌های تمام‌شده', '۱۸', 'از ابتدا'))
    queue = ''.join('<li class="bp-li"><span class="bp-li__ico" style="background:rgba(17,75,95,.08);color:var(--mns-navy)">%s</span><div><b>%s <span class="bp-small">· %s</span></b><span class="s">%s · %s</span></div>%s<span class="bp-btn bp-btn--sm bp-btn--primary">بررسی و نسخه</span></li>'
                    % (ic('file-text'), n, a, d, t, '') for n, a, s, tone, d, t in PATS[:2])
    left = ('<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s آماده بررسی شما</h2><span class="bp-badge bp-badge--navy">۲ بیمار</span></div>'
            '<ul class="bp-list">%s</ul></div>' % (ic('clock'), queue))
    recent = ''.join('<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>%s</b><span class="s">%s</span></div>%s<span class="go">%s</span></li>'
                     % (ic('user'), n, d, doc_badge(s, tone), ic('chevron')) for n, a, s, tone, d, t in PATS[2:5])
    left += ('<div class="bp-card bp-card--flush" style="margin-top:24px"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s بیماران دیگر</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همهٔ بیماران</a></div>'
             '<ul class="bp-list">%s</ul></div>' % (ic('users'), recent))
    side = ('<div class="bp-stack"><div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s وضعیت شما</h2>%s'
            '<p class="bp-small" style="margin:10px 0 0">روی بیمارانی که بدون لینک می‌آیند اثر دارد؛ لینک خودتان همیشه کار می‌کند.</p></div>'
            '<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s لینک معرفی بیمار</h2>%s</div>'
            '<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:8px">%s امتیاز شما</h2><div class="bp-between"><b style="font-size:1.5rem;color:var(--mns-heading)">۴٫۷ <small class="bp-small">از ۵</small></b><span class="bp-small">۱۸ دوره</span></div></div></div>'
            % (ic('user-check'), accept_switch(), ic('user-plus'), link_box(True), ic('star')))
    body += kpis + '<div class="bp-grid bp-grid--side">%s%s</div>' % ('<div>%s</div>' % left, side)
    page('d03-dashboard', 'D-03', 'داشبورد پزشک', 'سوییچ در دسترس بودن همان سوییچ پرستار است', shell('doctor', 'dashboard', body))


def d04_patients():
    body = ph('بیماران من', 'users', 'همهٔ بیمارانی که با لینک شما آمده‌اند یا به شما سپرده شده‌اند.')
    filt = ('<div class="bp-between" style="margin-bottom:16px"><div class="bp-chips"><span class="bp-chip is-on">همه · ۶</span><span class="bp-chip">آماده بررسی · ۲</span>'
            '<span class="bp-chip">در حال پایش · ۲</span><span class="bp-chip">در انتظار پرداخت · ۱</span><span class="bp-chip">پایان · ۱</span></div>'
            '<div style="width:260px" class="mns-na">%s</div></div>' % fld('', '', 'search', req=False, ph='جست‌وجوی نام یا موبایل').replace('<span class="mns-field-block__label"></span>', ''))
    rows = ''.join('<tr><td><b style="color:var(--mns-heading)">%s</b><div class="bp-small">%s</div></td><td>%s</td><td class="bp-small">%s</td><td class="bp-small">%s</td><td>%s</td></tr>'
                   % (n, a, doc_badge(s, tone), d, t, '<span class="bp-btn bp-btn--sm bp-btn--primary">بررسی و نسخه</span>' if tone == 'navy' else '<span class="bp-btn bp-btn--sm bp-btn--quiet">مشاهده</span>')
                   for n, a, s, tone, d, t in PATS)
    body += filt + ('<div class="bp-card bp-card--flush"><table class="bp-table"><thead><tr><th>بیمار</th><th>وضعیت دوره</th><th>جزئیات</th><th>آخرین تغییر</th><th></th></tr></thead><tbody>%s</tbody></table></div>' % rows)
    page('d04-patients', 'D-04', 'بیماران من', 'فیلتر وضعیت + جست‌وجو', shell('doctor', 'patients', body))


def d05_review():
    hist = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:16px">%s پروندهٔ اولیه</h2>'
            '<div class="bp-facts" style="--n:4;margin-bottom:16px"><div><span>سن و جنسیت</span><b>۵۴ · مرد</b></div><div><span>قد و وزن</span><b>۱۷۵ · ۸۶</b></div><div><span>BMI</span><b>۲۸٫۱</b></div><div><span>بیمه</span><b>تأمین اجتماعی</b></div></div>'
            '<table class="bp-table"><tbody>'
            '<tr><td class="bp-small" style="width:200px">سابقهٔ فشار خون</td><td>دارد، ۳ تا ۵ سال · بستری نشده</td></tr>'
            '<tr><td class="bp-small">سوابق بیماری</td><td>دیابت، چربی خون</td></tr>'
            '<tr><td class="bp-small">داروهای فعلی</td><td>لوزارتان ۵۰ میلی‌گرم، روزی ۱ بار صبح · آتورواستاتین ۲۰ میلی‌گرم، روزی ۱ بار شب</td></tr>'
            '<tr><td class="bp-small">وضعیت فعلی</td><td>سردرد</td></tr>'
            '<tr><td class="bp-small">توضیح بیمار</td><td>قرص فشار فعلی دیگر خوب اثر نمی‌کند؛ صبح‌ها سرم سنگین است.</td></tr></tbody></table></div>' % ic('file-text'))
    avg = ('<div class="bp-stats" style="--n:4;margin-bottom:16px">%s%s%s%s</div>'
           % (stat('میانگین صبح', bp(147, 93), 'هر دو دست'), stat('میانگین شب', bp(144, 91), 'هر دو دست'), stat('بیشترین', bp(151, 96), 'روز ۱ · ۱۶:۰۰'), stat('بالای ۱۴۰/۹۰', '۷ نوبت از ۷', 'یک نوبت ثبت نشد')))
    per = ('<table class="bp-table" style="margin-bottom:18px"><thead><tr><th>میانگین هر نوبت</th><th>۸:۰۰</th><th>۱۲:۰۰</th><th>۱۶:۰۰</th><th>۲۲:۰۰</th></tr></thead><tbody>'
           '<tr><td class="bp-small"><span class="r">■</span> دست راست</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td></tr>'
           '<tr><td class="bp-small"><span class="l">■</span> دست چپ</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td></tr>'
           '<tr><td class="bp-small">ضربان</td><td class="num">۷۷</td><td class="num">۸۱</td><td class="num">۸۶</td><td class="num">۷۹</td></tr></tbody></table>'
           % (bp(147, 94), bp(141, 90), bp(150, 96), bp(144, 91), bp(144, 91), bp(138, 87), bp(146, 92), bp(141, 89)))
    rep = ('<div class="bp-card"><div class="bp-card__head"><h2 class="bp-card__title">%s گزارش پایش اولیه</h2><span class="bp-btn bp-btn--sm">%s دانلود PDF گزارش</span></div>'
           '%s%s%s<div style="margin-top:8px">%s</div><div class="bp-divider"></div><h2 class="bp-card__title" style="margin-bottom:6px">%s ضربان قلب</h2>%s</div>'
           % (ic('chart-trend'), ic('download'), avg, per, chart_bp(READ, 836, 300), LEGEND_BP, ic('pulse-heart'), chart_hr(READ, 836, 180)))
    slots = '<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s همهٔ نوبت‌ها با حالت و علائم</h2></div>%s</div>' % (ic('list'), slot_rows(READ))
    dec = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:6px">%s تصمیم شما</h2><p class="bp-muted" style="margin-bottom:16px">بعد از ثبت، به بیمار پیامک می‌رود.</p>'
           '<div class="bp-choices" style="grid-template-columns:repeat(3,1fr)">'
           '<div class="bp-choice is-on"><span class="bp-choice__ico">%s</span><div><b>نوشتن نسخه</b><span>دستور دارویی و کد پیگیری نسخه</span></div><span class="bp-radio"></span></div>'
           '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>فشار طبیعی است؛ دو روز دیگر پایش کند</b><span>بدون نسخه، پایش ۲ روزه دوباره باز می‌شود</span></div><span class="bp-radio"></span></div>'
           '<div class="bp-choice"><span class="bp-choice__ico">%s</span><div><b>مراجعهٔ حضوری لازم است</b><span>دوره با این توصیه بسته می‌شود</span></div><span class="bp-radio"></span></div>'
           '</div><div style="margin-top:20px" class="mns-na">%s</div><div class="bp-actions"><button class="mns-submit-btn" style="margin-top:6px">ادامه: نوشتن نسخه</button></div></div>'
           % (ic('check-circle'), ic('rx'), ic('repeat'), ic('building'), area('پیام به بیمار', 'توضیح کوتاه برای بیمار… (اختیاری)')))
    head = ph('علی احمدی', 'user', 'دورهٔ شمارهٔ ۳ · ۵۴ ساله · مرد · ثبت‌نام با لینک شما', back='بیماران من', badge=doc_badge('آماده بررسی شما', 'navy'))
    body = head + ('<div class="bp-stack">%s%s%s%s</div>' % (hist, rep, slots, dec))
    page('d05-review', 'D-05', 'بررسی دورهٔ بیمار (گزارش + تصمیم)', 'پرونده، گزارش ۸ نوبت، میانگین هر نوبت، نمودارها و سه تصمیم', shell('doctor', 'patients', body))


def d06_prescribe():
    def drug_row(i, latin, fa_name, dose, route, freq, when, dur, note):
        return ('<div class="bp-card" style="padding:18px 20px"><div class="bp-between" style="margin-bottom:12px"><b style="color:var(--mns-heading)">داروی %s</b><span class="bp-trash">%s</span></div>'
                + row(fld('نام دارو (لاتین)', latin, 'pill', ltr=True), fld('نام فارسی', fa_name, 'pill', req=False), fld('دوز', dose, 'activity', ltr=True), cols=3)
                + row(fld('طریقهٔ مصرف', route, 'pill', sel=True), fld('دفعات مصرف', freq, 'repeat', sel=True), fld('زمان مصرف', when, 'clock', sel=True), fld('مدت و تعداد', dur, 'calendar'), cols=4)
                + fld('توضیحات', note, 'info', req=False) + '</div>') % (fa(i), ic('trash'))
    drugs = (drug_row(1, 'Losartan 50 mg', 'لوزارتان ۵۰ میلی‌گرم', '50 mg', 'خوراکی', 'روزی ۱ بار', 'صبح', '۳ ماه · ۹۰ عدد', 'کنترل فشار خون')
             + drug_row(2, 'Bisoprolol 5 mg', 'بیسوپرولول ۵ میلی‌گرم', '5 mg', 'خوراکی', 'روزی ۱ بار', 'صبح', '۳ ماه · ۹۰ عدد', 'کنترل ضربان قلب و فشار خون'))
    left = ('<div class="bp-stack mns-na">%s<span class="bp-add">%s افزودن دارو</span>'
            '<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:16px">%s کد پیگیری و پیام</h2>%s%s</div></div>'
            % (drugs, ic('plus'), ic('pill'), row(fld('کد پیگیری نسخه (سامانهٔ بیمه)', '۴۸۲۷۳', 'file-text', ltr=True), fld('اعتبار تا', '۱۴۰۵/۱۲/۱۴', 'calendar')),
               area('پیام به بیمار', 'مثلاً از فردا صبح شروع کنید و بعد از ۵ روز دوباره فشار بگیرید…')))
    side = ('<div class="bp-stack" style="position:sticky;top:16px"><div class="bp-card">%s<div class="bp-divider"></div>'
            '<div class="bp-facts" style="--n:2"><div><span>میانگین صبح</span><b>%s</b></div><div><span>میانگین شب</span><b>%s</b></div></div></div>'
            '<div class="bp-card"><span class="bp-btn bp-btn--quiet" style="width:100%%;margin-bottom:12px">%s پیش‌نمایش نسخه</span>'
            '<button class="mns-submit-btn">ثبت نسخه و ارسال پیامک به بیمار</button>'
            '<p class="bp-small" style="margin:10px 0 0">بعد از ثبت، نسخه قابل ویرایش نیست.</p></div></div>'
            % ('<div class="bp-doc"><span class="bp-doc__av">ع</span><div><b>علی احمدی</b><span>۵۴ ساله · مرد · BMI ۲۸٫۱</span></div><div></div></div>', bp(147, 93), bp(144, 91), ic('file-text')))
    body = ph('نوشتن نسخه', 'rx', 'دستور دارویی را مثل نسخهٔ کاغذی پر کنید؛ بیمار همین را در پنل و PDF می‌بیند.', back='بازگشت به گزارش بیمار')
    strip = ('<div class="bp-card" style="margin-bottom:24px;padding:16px 20px"><div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 360px;align-items:center">'
             '<div class="bp-doc"><span class="bp-doc__av">ع</span><div><b>علی احمدی</b><span>۵۴ ساله · مرد · BMI ۲۸٫۱ · داروهای فعلی: لوزارتان ۵۰، آتورواستاتین ۲۰</span></div><div></div></div>'
             '<div class="bp-facts" style="--n:2"><div><span>میانگین صبح</span><b>%s</b></div><div><span>میانگین شب</span><b>%s</b></div></div></div></div>' % (bp(147, 93), bp(144, 91)))
    bar = ('<div class="bp-card" style="margin-top:24px;padding:16px 20px"><div class="bp-between"><span class="bp-small">بعد از ثبت، نسخه قابل ویرایش نیست و به بیمار پیامک می‌رود.</span>'
           '<div class="bp-row"><span class="bp-btn bp-btn--quiet">%s پیش‌نمایش نسخه</span><button class="mns-submit-btn" style="width:auto;min-width:260px">ثبت نسخه و ارسال پیامک</button></div></div></div>' % ic('file-text'))
    body += strip + left + bar
    page('d06-prescribe', 'D-06', 'نوشتن نسخه', 'فیلدها مطابق طرح نسخهٔ کارفرما؛ پیش‌نمایش = P-09', shell('doctor', 'patients', body))


def d07_invite():
    body = ph('معرفی بیمار', 'link-invite', 'لینک را برای بیمار بفرستید؛ بیمار با همین لینک به شما وصل می‌شود.')
    share = ('<div class="bp-card"><h2 class="bp-card__title" style="margin-bottom:12px">%s لینک اختصاصی شما</h2>%s'
             '<p class="bp-small" style="margin:10px 0 0">هر بیماری که با این لینک ثبت‌نام کند، دوره‌اش با شما خواهد بود. لینک برای هر بیمار ۷ روز معتبر است.</p></div>' % (ic('copy'), link_box()))
    sms = ('<div class="bp-card mns-na"><h2 class="bp-card__title" style="margin-bottom:12px">%s ارسال لینک با پیامک</h2>%s'
           '<button class="mns-submit-btn" style="margin-top:4px">ارسال پیامک دعوت</button></div>' % (ic('sms-quota'), fld('موبایل بیمار', '', 'phone', ph='۰۹۱۲ ۰۰۰ ۰۰۰۰', ltr=True)))
    rows = ''.join('<tr><td><b style="color:var(--mns-heading)">%s</b></td><td class="bp-small">%s</td><td>%s</td></tr>' % (a, b, c) for a, b, c in (
        ('۰۹۱۲ ۱۱۱ ۲۲۳۳', 'پیامک · ۱۴۰۵/۰۹/۱۳', doc_badge('ثبت‌نام کرد · در انتظار پرداخت', 'warn')),
        ('۰۹۳۵ ۴۴۴ ۵۵۶۶', 'پیامک · ۱۴۰۵/۰۹/۱۰', doc_badge('پرداخت کرد', 'ok')),
        ('۰۹۱۹ ۷۷۷ ۸۸۹۹', 'پیامک · ۱۴۰۵/۰۸/۲۸', doc_badge('منقضی شد', 'muted'))))
    hist = '<div class="bp-card bp-card--flush"><div class="bp-card__head" style="padding:18px 20px 0"><h2 class="bp-card__title">%s دعوت‌های پیامکی</h2></div><table class="bp-table"><thead><tr><th>موبایل</th><th>ارسال</th><th>وضعیت</th></tr></thead><tbody>%s</tbody></table></div>' % (ic('list'), rows)
    body += '<div class="bp-grid bp-grid--2" style="margin-bottom:24px">%s%s</div>%s' % (share, sms, hist)
    page('d07-invite', 'D-07', 'معرفی بیمار', 'کپی لینک + ارسال پیامک دعوت', shell('doctor', 'invite', body))


def d08_ratings():
    cats = [('سرعت پاسخ', 'از پایان پایش تا نوشتن نسخه', 'clock', 4.6), ('وضوح توضیحات', 'دستور مصرف و پیام شما', 'file-text', 4.8), ('رضایت از روند درمان', 'نتیجهٔ کلی دوره', 'heart', 4.7)]
    st = lambda v: ('<span class="mns-nrt__stars"><span class="mns-nrt__stars-row">%s</span><span class="mns-nrt__stars-fill" style="width:%d%%"><span class="mns-nrt__stars-row">%s</span></span></span>'
                    % (ic('star') * 5, round(v / 5 * 100), ic('star') * 5))
    lis = ''.join('<li class="mns-nrt__cat"><span class="mns-nrt__cat-ico">%s</span><span class="mns-nrt__cat-text"><b>%s</b><small>%s</small></span>'
                  '<span class="mns-nrt__cat-val">%s<small>از ۵</small></span><span class="mns-nrt__meter"><span style="width:%d%%"></span></span></li>'
                  % (ic(i), n, s, fa(str(v).replace('.', '٫')), round(v / 5 * 100)) for n, s, i, v in cats)
    body = ('<div class="mns-ncl mns-nrt"><header class="arp-refs__head mns-ncl__top"><div class="arp-refs__intro"><h1 class="arp-refs__title mns-ncl__title"><span class="arp-refs__title-icon">%s</span>'
            '<span class="arp-refs__title-text">امتیازهای من</span></h1><p class="arp-refs__lead mns-ncl__sub">میانگین نظر بیماران دربارهٔ شما. نام بیمار و متن نظرها نمایش داده نمی‌شود.</p></div></header>'
            '<div class="mns-nrt__main"><section class="mns-nrt__sec mns-nrt__sec--hero"><div class="mns-nrt__sh"><h2 class="mns-nrt__sh-title">میانگین کلی</h2></div>'
            '<div class="mns-nrt__card mns-nrt__hero"><p class="mns-nrt__score"><b>۴٫۷</b><small>از ۵</small></p>%s'
            '<ul class="mns-nrt__facts"><li><b>۱۵</b><span>امتیاز</span></li><li><b>۱۸</b><span>دورهٔ تمام‌شده</span></li></ul></div></section>'
            '<section class="mns-nrt__sec mns-nrt__sec--cats"><div class="mns-nrt__sh"><h2 class="mns-nrt__sh-title">میانگین هر دسته</h2></div>'
            '<ul class="mns-nrt__card mns-nrt__cats">%s<li class="mns-nrt__cats-foot">بیمار در پایان هر دوره به هر دسته از ۱ تا ۵ ستاره می‌دهد.</li></ul></section></div></div>') % (ic('star'), st(4.7), lis)
    page('d08-ratings', 'D-08', 'امتیازهای من (پزشک)', 'همان صفحهٔ امتیاز پرستار، بدون نشان‌ها', shell('doctor', 'ratings', body))


def d09_finance():
    body = ph('مالی', 'earnings', 'سهم شما از هر دوره، بعد از پایان دوره به کیف پول مدیار شما واریز می‌شود.',
              actions='<span class="bp-btn">%s برداشت از کیف پول</span>' % ic('wallet'))
    body += '<div class="bp-stats" style="--n:3;margin-bottom:24px">%s%s%s</div>' % (
        stat('موجودی کیف پول', money(1240000) + ' <small>تومان</small>'), stat('واریز این ماه', money(450000) + ' <small>تومان</small>', '۶ دوره'), stat('سهم شما از هر دوره', '۵٪', 'تنظیم مدیر'))
    rows = ''.join('<tr><td><b style="color:var(--mns-heading)">%s</b><div class="bp-small">%s</div></td><td class="bp-small">%s</td><td class="num">%s تومان</td><td>%s</td></tr>' % r for r in (
        ('فاطمه صادقی', 'دورهٔ شمارهٔ ۱', '۱۴۰۵/۰۸/۲۰', money(75000), doc_badge('واریز شد', 'ok')),
        ('مهدی نوری', 'دورهٔ شمارهٔ ۲', '۱۴۰۵/۰۸/۱۴', money(75000), doc_badge('واریز شد', 'ok')),
        ('علی احمدی', 'دورهٔ شمارهٔ ۳', 'در جریان', money(75000), doc_badge('بعد از پایان دوره', 'muted'))))
    body += '<div class="bp-card bp-card--flush"><table class="bp-table"><thead><tr><th>بیمار و دوره</th><th>پایان دوره</th><th>سهم شما</th><th>وضعیت</th></tr></thead><tbody>%s</tbody></table></div>' % rows
    page('d09-finance', 'D-09', 'مالی پزشک', 'واریز به کیف پول سایت بعد از پایان دوره', shell('doctor', 'finance', body))


# ================================================================== revision 4 (owner feedback 2026-12-01):
# styled summary boxes, illustration slots, exact nursing province/city, partner-style finance, 10 SMS/day, landing.
STAT_LOOK = [('دست راست', 'arm-cuff', 'red'), ('دست چپ', 'arm-cuff', 'green'), ('ضربان', 'pulse-heart', 'navy'), ('میانگین صبح', 'clock', ''),
             ('میانگین شب', 'clock', 'navy'), ('بیشترین', 'flag', 'amber'), ('بالای', 'alert', 'red'), ('آماده بررسی', 'file-text', 'navy'),
             ('در حال پایش', 'bp-monitor', ''), ('در انتظار پرداخت', 'card', 'amber'), ('تمام‌شده', 'check-circle', 'green'),
             ('موجودی', 'wallet', 'teal'), ('واریز', 'earnings', 'green'), ('سهم', 'doc-share', '')]


def stat(lab, val, sub=''):
    icon, tone = 'activity', ''
    for key, i, t in STAT_LOOK:
        if key in lab:
            icon, tone = i, t
            break
    return ('<div class="bp-stat%s"><span class="bp-stat__ico">%s</span><span class="bp-stat__txt"><span>%s</span><b>%s</b>%s</span></div>'
            % ((' bp-stat--' + tone) if tone else '', ic(icon), lab, val, ('<small>%s</small>' % sub) if sub else ''))


def illu(name, w, h, size=''):
    """Empty slot for an AI vector (prompt in VECTOR-PROMPTS.md under the same name)."""
    return ('<div class="bp-illu" style="%s">%s<span>جای تصویر وکتور</span><b>%s</b><span>%s × %s</span></div>'
            % (size, ic('heart'), name, fa(w), fa(h)))


def prov_city(prov='', city='', menu=None):
    """Exactly the new-order wizard fields: searchable province, then city (disabled until a province is chosen)."""
    opt = '<span class="mns-field-block__opt">جستجو کنید</span>'

    def one(lab, val, icon, empty, m=None):
        ctrl = 'arp-field-block__control arp-field-block__control--select' + (' is-filled' if val else '') + (' is-open' if m else '') + ('' if val or lab == 'استان' or prov else ' is-disabled')
        menu_html = ''
        if m:
            menu_html = ('<ul class="arp-select__menu is-open"><li class="arp-select__search"><input class="arp-select__search-input" value="%s" placeholder="جست‌وجو…"></li>%s</ul>'
                         % (m[0], ''.join('<li class="arp-select__option%s">%s</li>' % (' is-selected' if o == val else '', o) for o in m[1:])))
        return ('<label class="mns-field-block"><span class="mns-field-block__label">%s<span class="mns-req">*</span>%s</span><span class="%s">'
                '<span class="arp-field-block__icon">%s</span><select class="arp-select-native" data-mns-enhanced="1"></select>'
                '<div class="arp-select"><button type="button" class="arp-select__trigger%s">%s</button>%s</div><span class="arp-field-block__chevron">%s</span></span></label>'
                % (lab, opt, ctrl, ic(icon), '' if val else ' is-placeholder', val or empty, menu_html, ic('chevron-down')))
    return ('<div class="mns-form-row--2 mns-na__row" style="grid-template-columns:repeat(2,minmax(0,1fr))">%s%s</div>'
            % (one('استان', prov, 'map-pin', 'انتخاب کنید', menu if menu and menu[0] == 'prov' else None),
               one('شهر', city, 'search', 'انتخاب کنید' if prov else 'ابتدا استان را انتخاب کنید', menu[1:] if menu and menu[0] == 'city' else None)))


def p01_entry():
    choice = lambda name, title, text: (
        '<div class="bp-choice" style="grid-template-columns:96px minmax(0,1fr) 24px;padding:16px 20px">%s<div><b>%s</b><span>%s</span></div><span class="bp-go">%s</span></div>'
        % (illu(name, 240, 240, 'width:96px;height:96px;padding:4px;font-size:.625rem'), title, text, ic('chevron')))
    body = site() + ('<div class="bp-public" style="width:min(760px,calc(100%% - 32px))"><div class="bp-card" style="padding:36px">'
                     '<span class="bp-badge">باشگاه فشار خون مدیار</span>'
                     '<h1 class="bp-hero__title" style="font-size:1.5rem">ورود به باشگاه فشار خون</h1>'
                     '<p class="bp-muted">نقش خود را انتخاب کنید. دفعه‌های بعد مستقیم به پنل خودتان می‌روید.</p>'
                     '<div class="bp-choices">%s%s</div></div></div>') % (
        choice('role-patient', 'بیمار هستم', 'فشار خونم را دو روز ثبت می‌کنم تا پزشک بررسی کند و نسخه بنویسد.'),
        choice('role-doctor', 'پزشک هستم', 'بعد از تأیید مدارک، لینک اختصاصی معرفی بیمار می‌گیرم و گزارش بیمارانم را می‌بینم.'))
    page('p01-entry', 'P-01', 'ورود به باشگاه (انتخاب نقش)', 'از دکمهٔ «ورود به باشگاه فشار خون» در پنل و بنر صفحهٔ اصلی', body)


def p02_invite():
    left = ('<div class="bp-card bp-hero__main"><span class="bp-badge bp-badge--navy">معرفی از طرف پزشک شما</span>'
            '<h1 class="bp-hero__title">شما از طرف پزشک خود به سامانهٔ پایش فشار خون مدیار معرفی شده‌اید.</h1>'
            '<p class="bp-muted" style="margin-bottom:24px">فشار خون خود را دو روز در خانه ثبت می‌کنید، پزشکتان گزارش را می‌بیند و برایتان دستور دارویی می‌نویسد.</p>'
            '<div class="bp-card" style="padding:16px 18px;margin-bottom:24px;background:#fafcfe">%s</div>'
            '<button class="mns-submit-btn">شروع ثبت‌نام</button>'
            '<p class="bp-small" style="text-align:center;margin:12px 0 0">قبلاً در مدیار حساب دارید؟ <a href="#" style="color:var(--mns-primary)">وارد شوید</a> تا به همین پزشک وصل شوید.</p></div>'
            % doc_chip('<span class="bp-badge bp-badge--ok">%s تأییدشده</span>' % ic('check')))
    right = ('<div class="bp-card" style="padding:28px">%s<h2 class="bp-card__title" style="margin-top:20px">%s روند کار</h2>'
             '<ol class="bp-steps4">'
             '<li><i>۱</i><div><b>ثبت‌نام و پرداخت</b><span>مشخصات، بیمه و پذیرش قوانین؛ هزینهٔ دوره %s تومان</span></div></li>'
             '<li><i>۲</i><div><b>پروندهٔ اولیه</b><span>سوابق، داروها و وضعیت فعلی شما برای پزشک</span></div></li>'
             '<li><i>۳</i><div><b>دو روز پایش</b><span>روزی ۴ نوبت فشار هر دو دست و ضربان، با پیامک یادآوری</span></div></li>'
             '<li><i>۴</i><div><b>نسخهٔ پزشک و پایش بعد از دارو</b><span>نسخه را در پنل می‌بینید و بعد از مصرف دارو دوباره ثبت می‌کنید</span></div></li>'
             '</ol></div>' % (illu('invite-hero', 960, 600, 'height:190px'), ic('list'), money(PRICE)))
    body = site() + '<div class="bp-public"><div class="bp-hero">%s%s</div></div>' % (left, right)
    page('p02-invite', 'P-02', 'صفحهٔ لینک معرفی پزشک', 'medyarco.com/bp/DR-7KQ2M', body)


def p03_signup():
    body = ph('عضویت در باشگاه فشار خون', 'user-plus', 'مشخصات خود را یک بار وارد کنید. بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.')
    body += ('<div class="bp-sheet mns-na">'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۱</span><h2 class="bp-sec__title">مشخصات فردی</h2></div>'
             + row(fld('نام', 'علی'), fld('نام خانوادگی', 'احمدی'), fld('کد ملی', '۰۰۱۲۳۴۵۶۷۸', 'id-card', ltr=True), cols=3)
             + row(fld('تاریخ تولد', '۱۳۵۱/۰۴/۲۰', 'calendar'), radios('جنسیت', ['زن', 'مرد'], 'مرد'), fld('شماره موبایل', PAT['phone'], 'phone', req=False, dis=True, ltr=True), cols=3)
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۲</span><h2 class="bp-sec__title">محل زندگی</h2><span class="bp-small">برای انتخاب پزشک نزدیک به شما</span></div>'
             + prov_city('تهران', '', ('city', 'ته', 'تهران', 'تهران‌سر', 'شهر جدید تهران')) + '<div style="height:150px"></div></div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۳</span><h2 class="bp-sec__title">بیمه</h2></div>'
             + row(fld('بیمهٔ پایه', 'تأمین اجتماعی', 'shield', sel=True), fld('شمارهٔ بیمه', '', 'file', req=False, ph='اختیاری', ltr=True), fld('بیمهٔ تکمیلی', '', 'shield', req=False, sel=True), cols=3)
             + '</div>'
             '<div class="bp-sec"><div class="bp-sec__head"><span class="bp-sec__n">۴</span><h2 class="bp-sec__title">پزشک شما</h2></div>'
             '<div class="bp-card" style="padding:16px 18px;background:#fafcfe">%s</div>'
             '<p class="bp-small" style="margin:12px 0 0">این پزشک از لینک معرفی مشخص شده و در طول دوره عوض نمی‌شود.</p></div>'
             '<div class="bp-sec"><div class="mns-na__check mns-na__rules" style="display:flex;align-items:center;gap:10px">'
             '<input type="checkbox" checked style="width:20px;height:20px;accent-color:var(--mns-primary);margin:0">'
             '<span style="font-size:.875rem"><a href="#" style="color:var(--mns-primary);font-weight:600">قوانین و رضایت‌نامه</a> پایش فشار خون و اشتراک اطلاعات پزشکی با پزشکم را می‌پذیرم.</span></div></div>'
             '<div class="bp-sticky"><span class="bp-small">بعد از ثبت، صفحهٔ دوره و پرداخت باز می‌شود.</span>'
             '<button class="mns-submit-btn" style="width:auto;min-width:240px">ثبت و رفتن به پرداخت</button></div>'
             '</div>') % doc_chip()
    page('p03-signup', 'P-03', 'عضویت بیمار در باشگاه', 'استان و شهر عیناً فیلدهای ثبت سفارش پرستاری (کشوی جست‌وجودار)', shell('patient', 'course', body))


def now_block(icon, title, text, action, tone, ill):
    cls = {'ok': ' bp-now-card--ok', 'warn': ' bp-now-card--warn'}.get(tone, '')
    return ('<div class="bp-card bp-now-card%s" style="display:grid;grid-template-columns:minmax(0,1fr) 200px;gap:24px;align-items:center">%s%s</div>'
            % (cls, now_card(icon, title, text, action, {'ok': 'bp-now__ico--ok', 'warn': 'bp-now__ico--warn'}.get(tone, '')).replace('grid-template-columns', 'x'), illu(ill, 400, 300, 'height:140px')))


def p04b_wait():
    body = course_head('<span class="bp-badge bp-badge--navy">در حال انتخاب پزشک</span>', 2)
    body = body.replace('پزشک: %s' % DOC['name'], 'پزشک: هنوز مشخص نشده')
    body += now_block('clock', 'در حال انتخاب پزشک برای شما هستیم',
                      'پرداخت شما ثبت شد. به‌زودی یک پزشک برایتان مشخص می‌شود و با پیامک خبر می‌دهیم؛ بعد از آن پرونده و پایش باز می‌شود.',
                      '<span class="bp-badge bp-badge--ok">%s پرداخت شد</span>' % ic('check'), '', 'waiting-doctor')
    page('p04b-wait-doctor', 'P-04b', 'دوره: منتظر تخصیص پزشک', 'بیمار بدون لینک، بعد از پرداخت', shell('patient', 'course', body))


def p08_ready():
    body = course_head('<span class="bp-badge bp-badge--ok">نسخهٔ پزشک آماده است</span>', 5)
    body += now_block('file-text', 'دکتر سعادت نسخهٔ شما را نوشت',
                      'کد پیگیری را در داروخانه بدهید و دارو را طبق دستور مصرف کنید. بعد از چند روز مصرف، پایش بعد از دارو را شروع کنید.',
                      '<span class="bp-btn bp-btn--primary">%s مشاهدهٔ نسخه</span>' % ic('file-text'), 'ok', 'prescription-ready')
    note = ('<div class="bp-card"><h2 class="bp-card__title">%s پیام پزشک</h2>'
            '<p style="margin:0;font-size:.9375rem;line-height:2.1;padding:16px 18px;background:#fafcfe;border-radius:12px;border:1px solid var(--mns-border)">فشار شما در دو روز گذشته بیشتر نوبت‌ها بالای ۱۴۰ بوده. لوزارتان را از فردا صبح شروع کنید و قهوهٔ عصر را کم کنید. بعد از ۵ روز مصرف، دوباره فشارتان را ثبت کنید.</p>'
            '<div class="bp-divider"></div>%s</div>' % (ic('edit'), doc_chip('<span class="bp-small">۱۴۰۵/۰۹/۱۴ · ۱۸:۲۰</span>')))
    p2 = ''.join('<li class="bp-slot" style="grid-template-columns:90px 1fr"><span class="bp-slot__time">روز %s</span><span>%s نوبت</span></li>' % (fa(d), fa(n)) for d, n in ((1, 4), (2, 3), (3, 2), (4, 1)))
    phase2 = ('<div class="bp-card"><h2 class="bp-card__title">%s پایش بعد از دارو</h2>'
              '<p class="bp-muted">هر وقت آماده بودید شروع کنید؛ ۴ روز با نوبت‌های کمتر در هر روز.</p>'
              '<ul class="bp-slots" style="border:1px solid var(--mns-border);border-radius:12px;margin-bottom:20px">%s</ul>'
              '<button class="mns-submit-btn">انتخاب زمان شروع</button></div>' % (ic('repeat'), p2))
    body += '<div class="bp-grid bp-grid--side" style="margin-top:24px">%s%s</div>' % (note, phase2)
    page('p08-rx-ready', 'P-08', 'دوره: نسخه آماده، شروع پایش بعد از دارو', 'بعد از تصمیم پزشک', shell('patient', 'course', body))


def p12_dash():
    body = ph('داشبورد', 'home', 'وضعیت دورهٔ فعلی و نوبت بعدی شما.')
    body += ('<div class="bp-welcome"><div><h2>سلام علی جان، نوبت بعدی امروز ساعت ۱۶:۰۰ است</h2>'
             '<p>پایش اولیه · روز ۲ از ۲ · ۵ نوبت از ۸ ثبت شده است. سر ساعت پیامک یادآوری می‌گیرید.</p>'
             '<span class="bp-btn bp-btn--primary">%s رفتن به دوره</span></div>%s</div>' % (ic('activity'), illu('patient-home', 440, 300)))
    body += '<div class="bp-track-card">%s</div>' % track(3)
    last = ('<div class="bp-card"><div class="bp-card__head"><h2 class="bp-card__title">%s آخرین ثبت</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همهٔ نوبت‌ها</a></div>'
            '<div class="bp-stats" style="--n:3">%s%s%s</div></div>'
            % (ic('activity'), stat('دست راست', bp(140, 89), 'امروز ۱۲:۰۰'), stat('دست چپ', bp(137, 86), 'امروز ۱۲:۰۰'), stat('ضربان', '۸۰', 'در دقیقه')))
    doc = ('<div class="bp-card"><h2 class="bp-card__title">%s پزشک این دوره</h2>%s'
           '<div class="bp-divider"></div><div class="bp-between"><div><b style="font-size:.875rem;color:var(--mns-heading)">پرستار هماهنگ‌کننده</b><div class="bp-small">مریم کریمی</div></div>'
           '<span class="bp-btn bp-btn--sm">%s تماس</span></div></div>' % (ic('user-check'), doc_chip(), ic('phone')))
    hist = ('<div class="bp-card bp-card--flush"><div class="bp-card__head"><h2 class="bp-card__title">%s دوره‌های قبلی</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همه</a></div><ul class="bp-list">'
            '<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>دورهٔ شمارهٔ ۲</b><span class="s">شهریور ۱۴۰۵ · فشار کنترل شد</span></div><span></span><span class="go">%s</span></li>'
            '<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>دورهٔ شمارهٔ ۱</b><span class="s">اردیبهشت ۱۴۰۵ · نیاز به مراجعهٔ حضوری</span></div><span></span><span class="go">%s</span></li></ul></div>'
            % (ic('list'), ic('check-circle'), ic('chevron'), ic('check-circle'), ic('chevron')))
    body += last.replace('<div class="bp-card">', '<div class="bp-card" style="margin-bottom:24px">', 1)
    body += '<div class="bp-grid bp-grid--side">%s%s</div>' % (hist, doc)
    page('p12-dashboard', 'P-12', 'داشبورد بیمار', '', shell('patient', 'dashboard', body))


def d01_signup():
    files = ''.join('<div class="mns-na__file-wrap"><label class="mns-na__file%s"><span class="mns-na__file-ico">%s</span><span class="mns-na__file-text"><b>%s<span class="mns-req">*</span></b><small>%s</small></span>'
                    '<span class="mns-na__file-btn">انتخاب فایل</span></label></div>' % (' is-filled' if f else '', ic(i), t, f or 'فایلی انتخاب نشده')
                    for t, i, f in (('کارت ملی', 'id-card', 'national-card.jpg'), ('کارت نظام پزشکی', 'license', 'mc-card.pdf'), ('پروانهٔ مطب', 'file-text', ''), ('تصویر مهر و امضا', 'edit', '')))
    form = ('<div class="arp-submit-card arp-submit-card--form"><div class="arp-submit-card__head"><h2 class="arp-submit-card__title">اطلاعات و مدارک</h2></div>'
            '<div class="mns-na__panel">'
            + row(fld('نام', 'مهدی'), fld('نام خانوادگی', 'سعادت'))
            + row(fld('شماره موبایل', '۰۹۱۲ ۸۷۶ ۵۴۳۲', 'phone', req=False, dis=True, ltr=True), fld('کد ملی', '۰۰۷۶۵۴۳۲۱۰', 'id-card', ltr=True))
            + row(fld('شمارهٔ نظام پزشکی', '۱۲۳۴۵۶', 'license', ltr=True), fld('تخصص', 'قلب و عروق', 'cap', sel=True))
            + prov_city('تهران', 'تهران')
            + fld('آدرس مطب', 'خیابان ولیعصر، …', 'building', req=False)
            + '<div class="mns-na__files" style="margin-top:20px"><p class="mns-na__subhead">مدارک <span>JPG، PNG، WEBP یا PDF؛ فقط برای بررسی مدیار استفاده می‌شود</span></p>%s</div>' % files
            + '<div class="mns-na__check mns-na__rules" style="display:flex;align-items:center;gap:10px;margin:20px 0"><input type="checkbox" checked style="width:20px;height:20px;accent-color:var(--mns-primary);margin:0">'
            '<span style="font-size:.875rem"><a href="#" style="color:var(--mns-primary);font-weight:600">قوانین همکاری پزشکان</a> با باشگاه فشار خون مدیار را می‌پذیرم.</span></div>'
            '<button class="arp-submit-btn mns-submit-btn">ثبت درخواست</button></div></div>')
    side = ('<div class="arp-submit-card">%s<h2 class="bp-card__title" style="margin-top:20px">%s بعد از ثبت درخواست</h2><ol class="bp-steps4">'
            '<li><i>۱</i><div><b>بررسی مدارک</b><span>هویت و صلاحیت حرفه‌ای شما بررسی می‌شود</span></div></li>'
            '<li><i>۲</i><div><b>پیامک نتیجه</b><span>تأیید یا دلیل رد درخواست برایتان پیامک می‌شود</span></div></li>'
            '<li><i>۳</i><div><b>لینک اختصاصی</b><span>در پنل، لینک معرفی بیمار برایتان فعال می‌شود</span></div></li></ol></div>' % (illu('doctor-join', 600, 400, 'height:160px'), ic('info')))
    body = site() + ('<div class="bp-public"><section class="arp-submit arp-signup mns-na" dir="rtl">'
                     '<header class="arp-refs__head"><div class="arp-refs__intro"><h1 class="arp-refs__title"><span class="arp-refs__title-icon">%s</span>'
                     '<span class="arp-refs__title-text">عضویت پزشک در باشگاه فشار خون</span></h1>'
                     '<p class="arp-refs__lead">اطلاعات و مدارک خود را وارد کنید. بعد از تأیید، لینک اختصاصی معرفی بیمار برایتان فعال می‌شود.</p></div></header>'
                     '<div class="bp-grid" style="grid-template-columns:minmax(0,1fr) 340px;align-items:start">%s%s</div></section></div>') % (ic('id-card'), form, side)
    page('d01-signup', 'D-01', 'عضویت پزشک', 'استان و شهر عیناً فیلدهای پرستاری', body)


def d02_pending():
    body = site() + ('<div class="bp-public" style="width:min(760px,calc(100%% - 32px))"><section class="arp-submit arp-signup mns-na" dir="rtl">'
                     '<div class="bp-card" style="text-align:center;padding:36px">%s'
                     '<h1 class="bp-hero__title" style="font-size:1.375rem;margin-top:20px">درخواست شما ثبت شد</h1>'
                     '<p class="bp-muted" style="max-width:560px;margin:0 auto 20px">اطلاعات و مدارک شما برای احراز هویت و تأیید صلاحیت حرفه‌ای بررسی خواهد شد. پس از تأیید، لینک اختصاصی معرفی بیماران برای شما فعال می‌شود و می‌توانید بیماران خود را به باشگاه فشار خون مدیار معرفی کنید.</p>'
                     '<div class="arp-notice" role="status" style="text-align:start">نتیجه با پیامک اطلاع داده می‌شود. نیازی به ارسال دوبارهٔ درخواست نیست.</div></div></section></div>') % illu('doctor-review', 480, 320, 'width:240px;height:160px;margin:0 auto')
    page('d02-pending', 'D-02', 'درخواست پزشک در صف بررسی', 'متن کارفرما', body)


def d03_dash():
    body = ph('داشبورد', 'home', 'بیمارانی که منتظر بررسی شما هستند و وضعیت بقیهٔ بیماران.')
    body += ('<div class="bp-welcome"><div><h2>سلام دکتر سعادت، ۲ گزارش منتظر بررسی شماست</h2>'
             '<p>قدیمی‌ترین گزارش از امروز ساعت ۲۲:۳۰ آماده است. بعد از نوشتن نسخه، به بیمار پیامک می‌رود.</p>'
             '<span class="bp-btn bp-btn--primary">%s بررسی اولین گزارش</span></div>%s</div>' % (ic('file-text'), illu('doctor-desk', 440, 300)))
    kpis = '<div class="bp-stats" style="--n:4;margin-bottom:24px">%s%s%s%s</div>' % (
        stat('آماده بررسی شما', '۲', 'بیمار'), stat('در حال پایش', '۲', 'بیمار'), stat('در انتظار پرداخت', '۱', 'بیمار'), stat('دوره‌های تمام‌شده', '۱۸', 'از ابتدا'))
    queue = ''.join('<li class="bp-li"><span class="bp-li__ico" style="background:rgba(17,75,95,.08);color:var(--mns-navy)">%s</span><div><b>%s <span class="bp-small">· %s</span></b><span class="s">%s · %s</span></div><span></span><span class="bp-btn bp-btn--sm bp-btn--primary">بررسی و نسخه</span></li>'
                    % (ic('file-text'), n, a, d, t) for n, a, s, tone, d, t in PATS[:2])
    left = ('<div class="bp-card bp-card--flush"><div class="bp-card__head"><h2 class="bp-card__title">%s آماده بررسی شما</h2><span class="bp-badge bp-badge--navy">۲ بیمار</span></div>'
            '<ul class="bp-list">%s</ul></div>' % (ic('clock'), queue))
    recent = ''.join('<li class="bp-li"><span class="bp-li__ico">%s</span><div><b>%s</b><span class="s">%s</span></div>%s<span class="go">%s</span></li>'
                     % (ic('user'), n, d, doc_badge(s, tone), ic('chevron')) for n, a, s, tone, d, t in PATS[2:5])
    left += ('<div class="bp-card bp-card--flush" style="margin-top:24px"><div class="bp-card__head"><h2 class="bp-card__title">%s بیماران دیگر</h2><a class="bp-small" href="#" style="color:var(--mns-primary)">همهٔ بیماران</a></div>'
             '<ul class="bp-list">%s</ul></div>' % (ic('users'), recent))
    side = ('<div class="bp-stack"><div class="bp-card"><h2 class="bp-card__title">%s وضعیت شما</h2>%s'
            '<p class="bp-small" style="margin:12px 0 0">روی بیمارانی که بدون لینک می‌آیند اثر دارد؛ لینک خودتان همیشه کار می‌کند.</p></div>'
            '<div class="bp-card"><h2 class="bp-card__title">%s لینک معرفی بیمار</h2>%s</div>'
            '<div class="bp-card"><h2 class="bp-card__title">%s امتیاز شما</h2><div class="bp-between"><b style="font-size:1.5rem;color:var(--mns-heading)">۴٫۷ <small class="bp-small">از ۵</small></b><span class="bp-small">۱۵ امتیاز · ۱۸ دوره</span></div></div></div>'
            % (ic('user-check'), accept_switch(), ic('user-plus'), link_box(True), ic('star')))
    body += kpis + '<div class="bp-grid bp-grid--side">%s%s</div>' % ('<div>%s</div>' % left, side)
    page('d03-dashboard', 'D-03', 'داشبورد پزشک', 'سوییچ در دسترس بودن همان سوییچ پرستار است', shell('doctor', 'dashboard', body))


def d07_invite():
    body = ph('معرفی بیمار', 'link-invite', 'لینک را برای بیمار بفرستید؛ بیمار با همین لینک به شما وصل می‌شود.')
    share = ('<div class="bp-card" style="display:grid;grid-template-columns:minmax(0,1fr) 180px;gap:20px;align-items:center"><div>'
             '<h2 class="bp-card__title">%s لینک اختصاصی شما</h2>%s'
             '<p class="bp-small" style="margin:12px 0 0">هر بیماری که با این لینک ثبت‌نام کند، دوره‌اش با شما خواهد بود. لینک برای هر بیمار ۷ روز معتبر است.</p></div>%s</div>'
             % (ic('link-invite'), link_box(True), illu('share-link', 360, 300, 'height:150px')))
    sms = ('<div class="bp-card mns-na"><h2 class="bp-card__title">%s ارسال لینک با پیامک</h2>%s'
           '<div class="bp-quota" style="margin:16px 0"><span>پیامک‌های امروز</span><span class="bp-quota__bar"><span style="width:30%%"></span></span><b style="color:var(--mns-heading)">۳ از ۱۰</b></div>'
           '<button class="mns-submit-btn">ارسال پیامک دعوت</button>'
           '<p class="bp-small" style="margin:12px 0 0">هر روز تا ۱۰ پیامک دعوت می‌توانید بفرستید. بعد از دهمین پیامک، دکمه تا فردا غیرفعال می‌شود و فقط کپی لینک کار می‌کند.</p></div>'
           % (ic('sms-quota'), fld('موبایل بیمار', '', 'phone', ph='۰۹۱۲ ۰۰۰ ۰۰۰۰', ltr=True)))
    rows = ''.join('<tr><td><b style="color:var(--mns-heading)" dir="ltr">%s</b></td><td class="bp-small">%s</td><td>%s</td></tr>' % (a, b, c) for a, b, c in (
        ('۰۹۱۲ ۱۱۱ ۲۲۳۳', 'امروز ۱۰:۱۲', doc_badge('ثبت‌نام کرد · در انتظار پرداخت', 'warn')),
        ('۰۹۳۵ ۴۴۴ ۵۵۶۶', '۱۴۰۵/۰۹/۱۰', doc_badge('پرداخت کرد', 'ok')),
        ('۰۹۱۹ ۷۷۷ ۸۸۹۹', '۱۴۰۵/۰۸/۲۸', doc_badge('منقضی شد', 'muted'))))
    hist = '<div class="bp-card bp-card--flush"><div class="bp-card__head"><h2 class="bp-card__title">%s دعوت‌های پیامکی</h2></div><table class="bp-table"><thead><tr><th>موبایل</th><th>ارسال</th><th>وضعیت</th></tr></thead><tbody>%s</tbody></table></div>' % (ic('list'), rows)
    share = share.replace('grid-template-columns:minmax(0,1fr) 180px', 'grid-template-columns:minmax(0,1fr) 240px;margin-bottom:24px').replace(link_box(True), link_box())
    body += share + '<div class="bp-grid" style="grid-template-columns:400px minmax(0,1fr);align-items:start">%s%s</div>' % (sms, hist)
    page('d07-invite', 'D-07', 'معرفی بیمار', 'کپی لینک + پیامک دعوت (حداکثر ۱۰ پیامک در روز)', shell('doctor', 'invite', body))


def d09_finance():
    """Same page as the partner panel «پورسانت من»: header, filter card, table card, pager."""
    chev = ic('chevron-down')
    sel = lambda lab, val: ('<label class="arp-field-block"><span class="arp-field-block__label">%s</span><span class="arp-field-block__control arp-field-block__control--select is-filled">'
                            '<select class="arp-select-native" data-mns-enhanced="1"></select><div class="arp-select"><button type="button" class="arp-select__trigger">%s</button></div>'
                            '<span class="arp-field-block__chevron">%s</span></span></label>' % (lab, val, chev))
    rows = [
        ('۱۴۰۵/۰۸/۲۰', 'فاطمه صادقی', 'دورهٔ شمارهٔ ۱', money(75000), ('واریز شد', 'done'), '۱۴۰۵/۰۸/۲۰', '4821-77'),
        ('۱۴۰۵/۰۸/۱۴', 'مهدی نوری', 'دورهٔ شمارهٔ ۲', money(75000), ('واریز شد', 'done'), '۱۴۰۵/۰۸/۱۴', '4790-12'),
        ('۱۴۰۵/۰۹/۱۲', 'علی احمدی', 'دورهٔ شمارهٔ ۳', money(75000), ('بعد از پایان دوره', 'waiting'), '', ''),
        ('۱۴۰۵/۰۷/۰۲', 'رضا رستمی', 'دورهٔ شمارهٔ ۱', '۰', ('لغو شد', 'cancel'), '', ''),
    ]
    trs = ''.join('<tr><td class="arp-table__num">%s</td><td>%s</td><td>سهم دوره<br><span class="arp-table__muted">%s · %s</span></td>'
                  '<td class="arp-comm__amount"><strong>%s</strong> تومان</td><td><span class="arp-status arp-status--%s">%s</span></td>'
                  '<td>%s</td><td class="arp-comm__tracking" dir="ltr">%s</td></tr>'
                  % (fa(i + 1), d, n, c, a, st[1], st[0], pd or '<span class="arp-table__dash">–</span>', fa(tr) if tr else '<span class="arp-table__dash">–</span>')
                  for i, (d, n, c, a, st, pd, tr) in enumerate(rows))
    body = ('<section class="arp-refs arp-comm" dir="rtl"><header class="arp-refs__head"><div class="arp-refs__intro"><h1 class="arp-refs__title">'
            '<span class="arp-refs__title-icon">%s</span><span class="arp-refs__title-text">مالی</span></h1>'
            '<p class="arp-refs__lead">سهم شما از هر دوره و وضعیت واریز آن به کیف پول مدیار</p></div></header>'
            '<form class="arp-card arp-refs-filters arp-refs-filters--3">%s%s<div class="arp-refs-filters__reset"><a href="#">%s حذف همه فیلترها</a></div></form>'
            '<div class="arp-card arp-card--table"><div class="arp-table-wrap"><table class="arp-table"><thead><tr><th class="arp-table__num">#</th><th>تاریخ ثبت</th><th>نوع</th>'
            '<th>مبلغ سهم</th><th>وضعیت پرداخت</th><th>تاریخ پرداخت</th><th>کد پیگیری</th></tr></thead><tbody>%s</tbody></table></div></div></section>'
            % (ic('wallet'), sel('وضعیت پرداخت', 'همه'), sel('بازهٔ زمانی', 'سه ماه اخیر'), ic('x'), trs))
    page('d09-finance', 'D-09', 'مالی پزشک', 'عیناً صفحهٔ «پورسانت من» پنل همکاران', shell('doctor', 'finance', body))


def l01_landing():
    chk = ic('check')
    cards = [('activity', 'پایش دو دست و ضربان', 'هر نوبت فشار هر دو دست و ضربان قلب را ثبت می‌کنید؛ نمودار همان لحظه ساخته می‌شود.'),
             ('user-check', 'بررسی پزشک متخصص', 'پزشک شما یا پزشکی که مدیار برایتان انتخاب می‌کند، گزارش کامل را می‌بیند.'),
             ('file-text', 'نسخه و پایش بعد از دارو', 'دستور دارویی با کد پیگیری نسخه، و پایش دوباره تا اثر دارو روشن شود.')]
    cases = [('case-new-diagnosis', 'تازه فشار خون بالا گرفته‌اید', 'پزشک قبل از تجویز، فشار چند نوبت شما را در خانه می‌خواهد.'),
             ('case-drug-not-working', 'دارو خوب اثر نمی‌کند', 'با دو روز پایش، پزشک دوز یا داروی بهتری می‌نویسد.'),
             ('case-other-conditions', 'دیابت یا بیماری کلیه دارید', 'کنترل دقیق فشار برای شما مهم‌تر است و پیگیری می‌خواهد.')]
    faq = [('هزینهٔ دوره چقدر است و چه چیزهایی را شامل می‌شود؟', 'هزینهٔ هر دوره %s تومان است و دو روز پایش، بررسی و نسخهٔ پزشک، پایش بعد از دارو و پیگیری مدیار را شامل می‌شود.' % money(PRICE)),
           ('دستگاه فشارسنج لازم است؟', 'بله، یک فشارسنج بازویی خانگی کافی است.'),
           ('نسخه در داروخانه معتبر است؟', 'پزشک نسخه را در سامانهٔ بیمهٔ خودش صادر می‌کند و کد پیگیری آن را به شما می‌دهد.'),
           ('اگر نوبتی را جا بیندازم چه می‌شود؟', 'نوبت بدون داده ثبت می‌شود و پزشک می‌بیند کدام نوبت جا افتاده است.')]
    html = ('<link rel="stylesheet" href="%swp-content/plugins/medyar-nursing-services/assets/css/care-landing.css">' % R) + site() + '<div style="width:min(1280px,calc(100% - 32px));margin:24px auto 0"><div class="mns-lp" dir="rtl">'
    html += ('<section class="mns-lp-hero" aria-labelledby="h1"><div class="mns-lp-hero__text">'
             '<h1 id="h1">باشگاه فشار خون مدیار<span>فشار خونتان را در خانه ثبت کنید؛ پزشک متخصص بررسی می‌کند</span></h1>'
             '<div class="mns-lp-hero__media">%s</div>'
             '<p class="mns-lp-lead">دو روز، روزی چهار نوبت فشار هر دو دست و ضربان را ثبت می‌کنید. پزشک گزارش و نمودار را می‌بیند، <strong>نسخه</strong> می‌نویسد و بعد از مصرف دارو دوباره پایش می‌کنید.</p>'
             '<div class="mns-lp-cta"><a class="mns-lp-btn mns-lp-btn--big" href="#">عضویت در باشگاه</a><a class="mns-lp-btn mns-lp-btn--big mns-lp-btn--ghost" href="#">پزشک هستم</a></div>'
             '<ul class="mns-lp-trust"><li>%sپزشکان تأییدشده</li><li>%sیادآوری پیامکی هر نوبت</li><li>%sنمودار و گزارش کامل</li></ul></div></section>'
             % (illu('lp-hero', 1200, 1020, 'height:420px'), chk, chk, chk))
    html += ('<section class="mns-lp-sec"><div class="mns-lp-head"><h2>در باشگاه چه می‌گیرید؟</h2><p>یک دورهٔ کامل، از ثبت فشار تا نسخه و پیگیری.</p></div><div class="mns-lp-cards">%s</div></section>'
             % ''.join('<a class="mns-lp-card" href="#"><span class="mns-lp-card__ico">%s</span><h3>%s</h3><p>%s</p></a>' % (ic(i), t, d) for i, t, d in cards))
    html += ('<section class="mns-lp-sec mns-lp-sec--dark"><div class="mns-lp-head"><h2>یک دوره در سه گام</h2></div><ol class="mns-lp-steps">%s</ol>'
             '<p class="mns-lp-center"><a class="mns-lp-btn mns-lp-btn--light mns-lp-btn--big" href="#">عضویت در باشگاه</a></p></section>'
             % ''.join('<li><span class="mns-lp-num">%s</span><h3>%s</h3><p>%s</p></li>' % (fa(i + 1), t, d) for i, (t, d) in enumerate([
                 ('ثبت‌نام و پرداخت', 'مشخصات، بیمه و پذیرش قوانین؛ پرداخت آنلاین یا از کیف پول.'),
                 ('دو روز پایش و نسخهٔ پزشک', 'روزی ۴ نوبت با پیامک یادآوری؛ بعد پزشک گزارش را می‌بیند و نسخه می‌نویسد.'),
                 ('پایش بعد از دارو', '۴ روز با نوبت‌های کمتر، تا اثر دارو روشن شود و مدیار نتیجه را پیگیری کند.')])))
    html += ('<section class="mns-lp-sec"><div class="mns-lp-head"><h2>باشگاه برای چه کسانی است؟</h2></div><div class="mns-lp-cases">%s</div></section>'
             % ''.join('<a class="mns-lp-case" href="#">%s<h3>%s</h3><p>%s</p><span class="mns-lp-go">عضویت در باشگاه</span></a>' % (illu(n, 1200, 900, 'width:100%;height:190px;margin-bottom:6px'), t, d) for n, t, d in cases))
    html += ('<section class="mns-lp-sec mns-lp-sec--soft mns-lp-sec--price"><div class="mns-lp-two"><div><div class="mns-lp-head mns-lp-head--start"><h2>هزینهٔ دوره</h2><p>یک مبلغ ثابت برای کل دوره، پیش از شروع پایش.</p></div>'
             '<ul class="mns-lp-notes"><li>%sپرداخت آنلاین با زرین‌پال یا از کیف پول مدیار</li><li>%sبدون هزینهٔ جداگانه برای ویزیت آنلاین پزشک</li><li>%sپیامک‌های یادآوری رایگان</li></ul>'
             '<a class="mns-lp-btn" href="#">عضویت و پرداخت</a></div>'
             '<table class="mns-lp-prices"><thead><tr><th>خدمت</th><th>هزینه (تومان)</th></tr></thead><tbody><tr><th>دورهٔ کامل پایش فشار خون</th><td>%s</td></tr></tbody></table></div></section>'
             % (chk, chk, chk, money(PRICE)))
    html += ('<section class="mns-lp-sec"><div class="mns-lp-who"><div>%s</div><div><div class="mns-lp-head mns-lp-head--start"><h2>پزشک هستید؟</h2><p>بیماران خود را با لینک اختصاصی به باشگاه معرفی کنید.</p></div>'
             '<ul class="mns-lp-why"><li><span class="mns-lp-card__ico">%s</span><div><h3>گزارش کامل در پنل</h3><p>نمودار دو دست، میانگین هر نوبت و علائم بیمار.</p></div></li>'
             '<li><span class="mns-lp-card__ico">%s</span><div><h3>نسخهٔ ساختاریافته</h3><p>دستور مصرف و کد پیگیری، با پیامک خودکار به بیمار.</p></div></li>'
             '<li><span class="mns-lp-card__ico">%s</span><div><h3>سهم از هر دوره</h3><p>بعد از پایان هر دوره به کیف پول شما واریز می‌شود.</p></div></li></ul>'
             '<a class="mns-lp-btn" href="#">عضویت پزشک</a></div></div></section>'
             % (illu('lp-doctor', 1000, 1050, 'height:420px'), ic('activity'), ic('file-text'), ic('wallet')))
    html += ('<section class="mns-lp-sec mns-lp-sec--soft"><div class="mns-lp-head"><h2>باشگاه‌های سلامت مدیار</h2><p>هر باشگاه یک بیماری مزمن را با همین روش پیگیری می‌کند.</p></div><div class="mns-lp-cards">%s</div></section>'
             % ''.join('<a class="mns-lp-card" href="#"><span class="mns-lp-card__ico">%s</span><h3>%s</h3><p>%s</p><span class="mns-lp-card__foot"><span class="mns-lp-price">%s</span></span></a>' % c for c in (
                 (ic('activity'), 'باشگاه فشار خون', 'پایش فشار دو دست و ضربان، نسخهٔ پزشک و پیگیری', '<b>فعال</b>'),
                 (ic('droplet' if 'droplet' in ICONS else 'pill'), 'باشگاه دیابت', 'پایش قند خون و دستور پزشک', 'به‌زودی'),
                 (ic('heart'), 'باشگاه چربی خون', 'پیگیری آزمایش و دارو', 'به‌زودی'))))
    html += ('<section class="mns-lp-sec mns-lp-sec--soft" id="faq"><div class="mns-lp-faq"><div class="mns-lp-head"><h2>پرسش‌های متداول</h2></div>%s</div></section>'
             % ''.join('<details%s><summary>%s</summary><p>%s</p></details>' % (' open' if i == 0 else '', q, a) for i, (q, a) in enumerate(faq)))
    html += ('<section class="mns-lp-final"><div class="mns-lp-final__row"><div><h2>فشار خونتان را جدی بگیرید</h2><p>عضویت چند دقیقه طول می‌کشد؛ پایش از هر ساعتی که بخواهید شروع می‌شود.</p></div>'
             '<div class="mns-lp-cta"><a class="mns-lp-btn mns-lp-btn--light mns-lp-btn--big" href="#">عضویت در باشگاه</a></div></div></section>')
    html += '</div></div>'
    page('l01-landing', 'L-01', 'لندینگ باشگاه فشار خون', 'همان قالب و کلاس‌های صفحهٔ «پرستاری در منزل»؛ برای باشگاه‌های بعدی هم استفاده می‌شود', html)


# ================================================================== revision 5 (owner feedback 2026-12-01):
# new icons, phase 2 starts with one button, landing with its own look and site-style SEO copy.
def p08_ready():
    body = course_head('<span class="bp-badge bp-badge--ok">نسخهٔ پزشک آماده است</span>', 5)
    body += now_block('rx', 'دکتر سعادت نسخهٔ شما را نوشت',
                      'کد پیگیری را در داروخانه بدهید و دارو را طبق دستور مصرف کنید. بعد از چند روز مصرف، پایش بعد از دارو را شروع کنید.',
                      '<span class="bp-btn bp-btn--primary">%s مشاهدهٔ نسخه</span>' % ic('rx'), 'ok', 'prescription-ready')
    note = ('<div class="bp-card"><h2 class="bp-card__title">%s پیام پزشک</h2>'
            '<p style="margin:0;font-size:.9375rem;line-height:2.1;padding:16px 18px;background:#fafcfe;border-radius:12px;border:1px solid var(--mns-border)">فشار شما در دو روز گذشته بیشتر نوبت‌ها بالای ۱۴۰ بوده. لوزارتان را از فردا صبح شروع کنید و قهوهٔ عصر را کم کنید. بعد از ۵ روز مصرف، دوباره فشارتان را ثبت کنید.</p>'
            '<div class="bp-divider"></div>%s</div>' % (ic('edit'), doc_chip('<span class="bp-small">۱۴۰۵/۰۹/۱۴ · ۱۸:۲۰</span>')))
    phase2 = ('<div class="bp-card" style="display:flex;flex-direction:column;gap:16px"><h2 class="bp-card__title" style="margin:0 !important">%s پایش بعد از دارو</h2>'
              '<p class="bp-muted" style="margin:0 !important">هر وقت آماده بودید، با دکمهٔ زیر پایش را شروع کنید. نوبت‌ها در همان ساعت‌های پایش اولیه است و سر هر نوبت پیامک می‌گیرید.</p>'
              '<button class="mns-submit-btn">%s شروع پایش بعد از دارو</button></div>' % (ic('start-phase'), ic('start-phase')))
    body += '<div class="bp-grid bp-grid--side" style="margin-top:24px">%s%s</div>' % (note, phase2)
    page('p08-rx-ready', 'P-08', 'دوره: نسخه آماده، شروع پایش بعد از دارو', 'شروع با یک دکمه؛ بدون پیش‌نمایش', shell('patient', 'course', body))


def i01_icons():
    cells = ''.join('<div style="display:flex;flex-direction:column;align-items:center;gap:10px;padding:18px 8px;border:1px solid var(--mns-border);border-radius:14px;background:#fff">'
                    '<span style="width:52px;height:52px;border-radius:14px;background:#e9f4fb;color:var(--mns-primary);display:flex;align-items:center;justify-content:center">%s</span>'
                    '<b style="font-size:.8125rem;color:var(--mns-heading)">%s</b><code style="font-size:.6875rem;color:#747474" dir="ltr">%s</code></div>'
                    % (ICONS[k].replace('class="mns-icon"', 'class="mns-icon" style="width:26px;height:26px"'), lab, k) for k, (lab, _) in NEW_ICONS.items())
    body = site() + ('<div class="bp-public"><div class="bp-card"><h2 class="bp-card__title">آیکن‌های جدید باشگاه</h2>'
                     '<p class="bp-muted">همان سبک آیکن‌های پرستاری (۲۴×۲۴، خط ۱٫۸، سرِ گرد). فایل SVG هر آیکن در پوشهٔ icons است.</p>'
                     '<div style="display:grid;grid-template-columns:repeat(6,1fr);gap:12px">%s</div></div></div>') % cells
    page('i01-icons', 'I-01', 'آیکن‌های جدید', 'برای افزودن به mns_icon()', body)


def l01_landing():
    chk = ic('check')
    hero_chart = chart_bp(READ, 520, 230)
    html = ('<link rel="stylesheet" href="../kit/landing.css">') + site() + '<div class="bp-lp" dir="rtl">'
    # hero
    html += ('<section class="bp-lp-hero"><div>'
             '<span class="bp-lp-eyebrow">%s باشگاه سلامت مدیار · فشار خون</span>'
             '<h1>پایش فشار خون در منزل، <em>با نظارت پزشک متخصص</em></h1>'
             '<p class="lead">فشار خونتان را دو روز در خانه ثبت کنید؛ متخصص قلب و عروق نمودار و گزارش شما را بررسی می‌کند، نسخهٔ آنلاین می‌نویسد و اثر دارو را با شما پیگیری می‌کنیم. بدون نوبت مطب و بدون رفت‌وآمد.</p>'
             '<div class="cta"><a class="bp-lp-btn" href="#">%s عضویت در باشگاه فشار خون</a><a class="bp-lp-btn bp-lp-btn--line" href="#">%s پزشک هستم</a></div>'
             '<div class="bp-lp-nums"><div><b>۲ روز</b><span>پایش اولیه در خانه</span></div><div><b>۸ نوبت</b><span>فشار هر دو دست و ضربان</span></div><div><b>۱ نسخه</b><span>از پزشک متخصص، آنلاین</span></div></div></div>'
             '<div class="bp-lp-stage"><div class="bp-lp-app"><div class="bp-lp-app__head"><b>نمودار فشار خون شما</b><span class="bp-badge bp-badge--navy">روز ۲ از ۲</span></div>%s'
             '<div class="bp-legend" style="margin-top:6px"><span class="r"><i></i><b>دست راست</b></span><span class="l"><i></i><b>دست چپ</b></span><span class="ref"><i class="dash"></i><b>مرز ۱۴۰/۹۰</b></span></div></div>'
             '<div class="bp-lp-chip" style="top:-18px;inset-inline-start:28px"><i>%s</i><span><b>نوبت بعدی ۱۶:۰۰</b>پیامک یادآوری فرستاده شد</span></div>'
             '<div class="bp-lp-chip" style="bottom:-20px;inset-inline-end:28px"><i class="ok">%s</i><span><b>نسخهٔ پزشک آماده است</b>دکتر سعادت · قلب و عروق</span></div></div></section>'
             % (ic('club-card'), ic('user-plus'), ic('stethoscope'), hero_chart, ic('sms-quota'), ic('rx')))
    # trust
    html += ('<div class="bp-lp-trust"><div><i>%s</i>پزشکان متخصص تأییدشده</div><div><i>%s</i>یادآوری پیامکی هر نوبت</div>'
             '<div><i>%s</i>نسخه با کد پیگیری بیمه</div><div><i>%s</i>پرداخت امن یا از کیف پول</div></div>'
             % (ic('stethoscope'), ic('sms-quota'), ic('rx'), ic('shield')))
    # why
    html += ('<section class="bp-lp-sec"><div class="bp-lp-why"><div><span class="bp-lp-eyebrow">%s کنترل فشار خون بالا</span>'
             '<h2>چرا ثبت فشار خون در خانه، تصمیم پزشک را دقیق‌تر می‌کند؟</h2>'
             '<p>یک بار اندازه‌گیری در مطب فقط یک لحظه از روز شماست؛ استرس رفت‌وآمد و محیط مطب هم می‌تواند عدد را بالاتر نشان دهد. وقتی فشار خون را در چند نوبت از روز و در آرامش خانه ثبت می‌کنید، پزشک تصویر واقعی‌تری از فشار صبح، عصر و شب شما می‌بیند.</p>'
             '<p>در باشگاه فشار خون مدیار، فشار <strong>هر دو دست</strong> و <strong>ضربان قلب</strong> را همراه با حالت و علائم هر نوبت ثبت می‌کنید. پزشک با همین گزارش، داروی مناسب را تجویز یا دوز داروی فعلی را تنظیم می‌کند.</p></div>'
             '<div class="bp-lp-facts">'
             '<div class="bp-lp-fact"><b>۴</b><span><strong>نوبت در روز</strong>صبح، ظهر، عصر و شب؛ از ساعتی که خودتان انتخاب می‌کنید</span></div>'
             '<div class="bp-lp-fact"><b>۲</b><span><strong>دست در هر نوبت</strong>اختلاف فشار دو دست برای پزشک نکتهٔ مهمی است</span></div>'
             '<div class="bp-lp-fact"><b>۱۰</b><span><strong>نوبت بعد از دارو</strong>تا اثر داروی جدید روشن شود</span></div></div></div></section>'
             % ic('home-measure'))
    # steps
    steps = [('user-plus', 'عضویت و پرداخت', 'مشخصات، بیمه و پذیرش قوانین؛ پرداخت آنلاین یا از کیف پول.'),
             ('bp-monitor', 'دو روز پایش در خانه', 'روزی ۴ نوبت فشار هر دو دست و ضربان؛ سر هر نوبت پیامک می‌گیرید.'),
             ('rx', 'بررسی و نسخهٔ آنلاین', 'متخصص گزارش و نمودار را می‌بیند و نسخه و دستور مصرف می‌نویسد.'),
             ('start-phase', 'پایش بعد از دارو', 'بعد از چند روز مصرف، با یک دکمه دوباره پایش را شروع می‌کنید.')]
    html += ('<section class="bp-lp-sec"><div class="bp-lp-title"><span class="bp-lp-eyebrow">%s ویزیت آنلاین فشار خون</span><h2>پایش فشار خون در منزل چطور انجام می‌شود؟</h2>'
             '<p>یک دورهٔ کامل در چهار گام؛ همهٔ مراحل از پنل خودتان در سایت مدیار.</p></div><div class="bp-lp-rail">%s</div></section>'
             % (ic('club-card'), ''.join('<div class="bp-lp-step"><i>%s</i><small>گام %s</small><h3>%s</h3><p>%s</p></div>' % (ic(i), fa(n + 1), t, d) for n, (i, t, d) in enumerate(steps))))
    # bento
    html += ('<section class="bp-lp-sec"><div class="bp-lp-title"><h2>هر آنچه برای کنترل فشار خون لازم دارید</h2><p>ابزاری ساده برای شما، و گزارشی کامل برای پزشکتان.</p></div><div class="bp-lp-bento">'
             '<div class="bp-lp-tile bp-lp-tile--wide bp-lp-tile--tint"><i>%s</i><h3>نمودار زندهٔ فشار هر دو دست</h3><p>با هر ثبت، نمودار فشار بالا و پایینِ دست راست و چپ و نمودار ضربان قلب ساخته می‌شود. نوبتی که جا بیفتد هم در نمودار مشخص است.</p></div>'
             '<div class="bp-lp-tile"><i>%s</i><h3>یادآوری پیامکی</h3><p>سر هر نوبت پیامک می‌گیرید تا هیچ اندازه‌گیری فراموش نشود.</p></div>'
             '<div class="bp-lp-tile"><i>%s</i><h3>نسخهٔ ساختاریافته</h3><p>نام دارو، دوز، دفعات و مدت مصرف، با کد پیگیری نسخه در داروخانه.</p></div>'
             '<div class="bp-lp-tile bp-lp-tile--wide"><i>%s</i><h3>گزارش کامل برای پزشک</h3><p>میانگین هر نوبت، بیشترین عدد، تعداد نوبت‌های بالای مرز و علائم ثبت‌شده؛ پزشک در یک نگاه وضعیت شما را می‌بیند.</p></div>'
             '</div></section>' % (ic('chart-trend'), ic('sms-quota'), ic('rx'), ic('file-text')))
    # who
    who = [('case-new-diagnosis', 'تازه فشار خون بالا گرفته‌اید', 'پزشک قبل از شروع دارو، فشار چند نوبت شما را در خانه می‌خواهد.'),
           ('case-drug-not-working', 'داروی فعلی خوب اثر نمی‌کند', 'با دو روز پایش، پزشک دوز یا داروی مناسب‌تری می‌نویسد.'),
           ('case-other-conditions', 'دیابت یا بیماری کلیه دارید', 'کنترل دقیق فشار برای شما اهمیت بیشتری دارد و پیگیری می‌خواهد.')]
    html += ('<section class="bp-lp-sec"><div class="bp-lp-title"><h2>باشگاه فشار خون برای چه کسانی مناسب است؟</h2></div><div class="bp-lp-who">%s</div></section>'
             % ''.join('<article>%s<div class="t"><h3>%s</h3><p>%s</p></div></article>' % (illu(n, 1200, 900), t, d) for n, t, d in who))
    # price
    html += ('<section class="bp-lp-sec"><div class="bp-lp-price"><div><span class="bp-lp-eyebrow">%s هزینهٔ پایش فشار خون</span><h2>یک مبلغ ثابت برای کل دوره</h2>'
             '<p>هزینهٔ دوره را یک بار و پیش از شروع پایش پرداخت می‌کنید؛ ویزیت آنلاین پزشک، نسخه و پایش بعد از دارو جداگانه هزینه ندارد. پرداخت با درگاه زرین‌پال یا از موجودی کیف پول مدیار انجام می‌شود.</p></div>'
             '<div class="bp-lp-plan"><span class="bp-badge">دورهٔ کامل پایش</span><div class="bp-lp-plan__top"><b>%s</b><span class="bp-small">تومان</span></div>'
             '<ul><li>%sدو روز پایش اولیه با پیامک یادآوری</li><li>%sبررسی گزارش و نسخهٔ آنلاین متخصص</li><li>%s۴ روز پایش بعد از دارو</li><li>%sپیگیری نتیجهٔ دوره توسط مدیار</li></ul>'
             '<a class="bp-lp-btn" href="#">عضویت و پرداخت</a></div></div></section>' % (ic('card'), money(PRICE), chk, chk, chk, chk))
    # doctors
    html += ('<section class="bp-lp-sec"><div class="bp-lp-doc">%s<div><span class="bp-lp-eyebrow">%s همکاری پزشکان</span><h2>پزشک هستید؟ بیماران فشار خونی خود را از راه دور پیگیری کنید</h2>'
             '<p>بعد از تأیید مدارک، لینک اختصاصی معرفی بیمار می‌گیرید. هر بیماری که با لینک شما عضو شود، گزارش کاملش در پنل شماست.</p>'
             '<ul><li><i>%s</i>گزارش و نمودار دو دست</li><li><i>%s</i>نسخهٔ ساختاریافته</li><li><i>%s</i>لینک و پیامک دعوت بیمار</li><li><i>%s</i>سهم شما از هر دوره</li></ul>'
             '<a class="bp-lp-btn bp-lp-btn--white" href="#">عضویت پزشک در باشگاه</a></div></div></section>'
             % (illu('lp-doctor', 1000, 1050), ic('stethoscope'), ic('chart-trend'), ic('rx'), ic('link-invite'), ic('doc-share')))
    # clubs
    clubs = [('bp-monitor', 'باشگاه فشار خون', 'پایش فشار دو دست، نسخه و پیگیری', '<span class="bp-badge bp-badge--ok">فعال</span>', ''),
             ('glucose', 'باشگاه دیابت', 'پایش قند خون و دستور پزشک', '<span class="bp-badge bp-badge--muted">به‌زودی</span>', ' is-soon'),
             ('lipid', 'باشگاه چربی خون', 'پیگیری آزمایش و دارو', '<span class="bp-badge bp-badge--muted">به‌زودی</span>', ' is-soon')]
    html += ('<section class="bp-lp-sec"><div class="bp-lp-title"><h2>باشگاه‌های سلامت مدیار</h2><p>برای هر بیماری مزمن، یک باشگاه با همین روش: پایش در خانه، بررسی پزشک و پیگیری.</p></div><div class="bp-lp-clubs">%s</div></section>'
             % ''.join('<div class="bp-lp-club%s"><i>%s</i><div><h3>%s</h3><p>%s</p></div>%s</div>' % (soon, ic(i), t, d, b) for i, t, d, b, soon in clubs))
    # guide
    toc = ['اندازه‌گیری درست فشار خون در خانه', 'کدام فشارسنج مناسب است؟', 'بهترین زمان اندازه‌گیری فشار', 'چه زمانی باید فوری اقدام کرد؟']
    html += ('<section class="bp-lp-sec"><div class="bp-lp-guide"><nav class="bp-lp-toc"><b>در این راهنما</b><ol>%s</ol></nav><article class="bp-lp-art">'
             '<h2>راهنمای اندازه‌گیری فشار خون در خانه</h2>'
             '<p>اندازه‌گیری درست، نیمی از کنترل فشار خون است. با رعایت چند نکتهٔ ساده، عددی که ثبت می‌کنید به فشار واقعی شما نزدیک‌تر است و پزشک تصمیم دقیق‌تری می‌گیرد.</p>'
             '<h3>اندازه‌گیری درست فشار خون در خانه</h3><ul><li>پنج دقیقه قبل از اندازه‌گیری آرام بنشینید و صحبت نکنید.</li><li>نیم ساعت قبل از اندازه‌گیری چای، قهوه و سیگار مصرف نکنید.</li><li>پشتتان به صندلی تکیه داشته باشد، پاها روی زمین و بازو هم‌سطح قلب.</li><li>کاف را روی پوست بازو ببندید، نه روی لباس.</li></ul>'
             '<h3>کدام فشارسنج مناسب است؟</h3><p>فشارسنج‌های دیجیتال <strong>بازویی</strong> برای استفادهٔ خانگی مناسب‌ترند. فشارسنج مچی یا انگشتی خطای بیشتری دارد.</p>'
             '<h3>بهترین زمان اندازه‌گیری فشار</h3><p>صبح بعد از بیدار شدن و پیش از مصرف دارو، و شب پیش از خواب. در باشگاه، چهار نوبت روزانه بر اساس ساعتی که خودتان انتخاب می‌کنید تنظیم می‌شود.</p>'
             '<h3>چه زمانی باید فوری اقدام کرد؟</h3><p class="note">باشگاه فشار خون جایگزین اورژانس نیست. در صورت درد قفسهٔ سینه، تنگی نفس شدید، ضعف ناگهانی یک سمت بدن یا اختلال در صحبت کردن، بی‌درنگ با <strong>۱۱۵</strong> تماس بگیرید.</p>'
             '</article></div></section>' % ''.join('<li%s><span>%s</span>%s</li>' % (' class="on"' if i == 0 else '', fa(i + 1), t) for i, t in enumerate(toc)))
    faq = [('هزینهٔ پایش فشار خون در منزل چقدر است؟', 'هزینهٔ هر دوره %s تومان است و پایش اولیه، بررسی و نسخهٔ پزشک، پایش بعد از دارو و پیگیری را شامل می‌شود.' % money(PRICE)),
           ('برای عضویت به دستگاه فشارسنج نیاز دارم؟', 'بله؛ یک فشارسنج دیجیتال بازویی خانگی کافی است.'),
           ('نسخهٔ آنلاین در داروخانه معتبر است؟', 'پزشک نسخه را در سامانهٔ بیمهٔ خودش صادر می‌کند و کد پیگیری آن را در پنل شما ثبت می‌کند.'),
           ('اگر یکی از نوبت‌ها را فراموش کنم چه می‌شود؟', 'نوبت بدون داده ثبت می‌شود و پزشک می‌بیند کدام نوبت جا افتاده است؛ بقیهٔ دوره ادامه پیدا می‌کند.'),
           ('پزشک خودم را می‌توانم انتخاب کنم؟', 'اگر پزشکتان عضو باشگاه است، با لینک او وارد شوید. در غیر این صورت مدیار پزشک مناسب را برایتان انتخاب می‌کند.'),
           ('بعد از شروع پایش می‌توانم دوره را لغو کنم؟', 'خیر؛ بعد از شروع پایش، دوره قابل لغو نیست. جزئیات در قوانین باشگاه آمده است.')]
    html += ('<section class="bp-lp-sec" id="faq"><div class="bp-lp-title"><h2>پرسش‌های متداول دربارهٔ پایش فشار خون</h2></div><div class="bp-lp-faq">%s</div></section>'
             % ''.join('<details%s><summary>%s</summary><p>%s</p></details>' % (' open' if i < 2 else '', q, a) for i, (q, a) in enumerate(faq)))
    html += ('<section class="bp-lp-final"><div><h2>فشار خونتان را امروز جدی بگیرید</h2><p>عضویت چند دقیقه طول می‌کشد و پایش را از هر ساعتی که بخواهید شروع می‌کنید.</p></div>'
             '<a class="bp-lp-btn bp-lp-btn--white" href="#">%s عضویت در باشگاه فشار خون</a></section></div>' % ic('user-plus'))
    page('l01-landing', 'L-01', 'لندینگ باشگاه فشار خون', 'ظاهر مستقل از لندینگ پرستاری؛ قالب برای باشگاه‌های بعدی', html)


if __name__ == '__main__':
    l01_landing()
    i01_icons()
    for f in (d01_signup, d02_pending, d03_dash, d04_patients, d05_review, d06_prescribe, d07_invite, d08_ratings, d09_finance):
        f()
    for f in (p01_entry, p02_invite, p03_signup, p03b_rules, p04_pay, p04b_wait, p05_history, p06_start, p07_monitor, p08_ready, p09_rx, p10_courses, p11_course, p12_dash):
        f()
    print('built', len(os.listdir(OUT)), 'pages')
