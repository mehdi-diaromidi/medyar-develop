# Builds the «states» sheets for variants 2-الف and 2-ب from one set of data.
import io, os

HERE = os.path.dirname(os.path.abspath(__file__))
ICONS = io.open(os.path.join(HERE, '..', 'icons.html'), encoding='utf-8').read()


def ic(name, extra=''):
    return '<svg%s><use href="#i-%s"/></svg>' % (extra, name)


SERVICES = [
    ('cal', 'نوبت‌های پزشک'),
    ('nurse', 'سفارش‌های پرستاری'),
    ('bag', 'آزمایش و دارو'),
    ('chat', 'گفت‌وگوها'),
    ('file', 'پرونده‌های پزشکی'),
]

SPEC = {'key': 'spec', 'name': 'پنل متخصص', 'icon': 'steth'}
NURSE = {'key': 'nurse', 'name': 'پنل پرستار', 'icon': 'nurse'}
AFF = {'key': 'aff', 'name': 'طرح همکاران', 'icon': 'users'}

# Four columns: three users + the «همکاری با مدیار» page.
USERS = [
    {
        'n': '۱', 'name': 'علی رضایی', 'title': 'فقط بیمار', 'sub': 'هیچ پنلی ندارد و درخواستی نداده',
        'line': '۸۶۶۵***۰۹۹۳', 'panels': [],
    },
    {
        'n': '۲', 'name': 'مریم احمدی', 'title': 'درخواست در حال بررسی', 'sub': 'بیمار؛ درخواست پرستاری داده و منتظر تأیید است',
        'line': 'کیف پول: ۴۸۰٬۰۰۰ تومان',
        'panels': [dict(NURSE, status='pending', note='در حال بررسی')],
    },
    {
        'n': '۳', 'name': 'دکتر سارا محمدی', 'title': 'دو نقش تأییدشده', 'sub': 'متخصص و همکار؛ خودش هم بیمار',
        'line': 'کیف پول: ۲٬۴۵۰٬۰۰۰ تومان',
        'panels': [dict(SPEC, status='ok', note='۵ نوبت امروز'), dict(AFF, status='ok', note='۲ معرفی تازه')],
    },
]


def me(u):
    return ('<div class="me"><div class="av">%s</div><div class="me__t"><div class="me__n">%s</div>'
            '<div class="me__s"><bdi dir="ltr">%s</bdi></div></div></div>') % (u['name'].replace('دکتر ', '')[0], u['name'], u['line'])


def coop_row(u, compact=False):
    """«همکاری با مدیار»: always there; the hint says what it offers to someone without any panel."""
    hint = ''
    if not u['panels']:
        hint = '<div class="hint">متخصص، پرستار یا معرف (همکار) مدیار شوید</div>'
    return ('<div class="it">%s<span class="it__l">همکاری با مدیار</span>%s</div>%s'
            % (ic('hand'), ic('left', ' class="chev"'), hint))


def foot_rows():
    return ('<div class="it">%s<span class="it__l">حساب و تنظیمات</span></div>'
            '<div class="it it--out">%s<span class="it__l">خروج</span></div>') % (ic('gear'), ic('out'))


# ----------------------------------------------------------------- variant الف
def panel_card(p):
    pend = p['status'] == 'pending'
    note = '<small class="cnt--p">%s</small>' % p['note'] if not pend else '<small style="color:var(--warn)">%s</small>' % p['note']
    return ('<div class="pcard%s"><div class="pcard__i">%s</div><div class="pcard__t"><b>%s</b>%s</div></div>'
            % (' pcard--pending' if pend else '', ic(p['icon']), p['name'], note))


def services_list():
    return ''.join('<div class="it">%s<span class="it__l">%s</span></div>' % (ic(i), t) for i, t in SERVICES)


def pop_a(u):
    out = '<div class="pop">' + me(u)
    if u['panels']:
        out += '<div class="sec"><div class="sec__h">پنل‌های من</div><div class="pcards">%s</div></div>' % ''.join(panel_card(p) for p in u['panels'])
    out += '<div class="sec"><div class="sec__h">خدمات من</div>%s</div>' % services_list()
    out += ('<div class="sec"><div class="it">%s<span class="it__l">اعلان‌ها</span><span class="badge">۲</span></div>%s%s</div>'
            % (ic('bell'), coop_row(u), foot_rows()))
    return out + '</div>'


def mob_a(u):
    out = ('<div class="phone"><div class="phone__in"><div class="full">'
           '<div class="p-bar"><span class="p-ic">%s</span><b style="color:var(--ink);font-size:13.5px">حساب من</b><span style="width:36px"></span></div>'
           % ic('left', ' style="transform:rotate(180deg)"'))
    out += me(u)
    if u['panels']:
        out += '<div class="sec__h" style="padding:6px 12px 0">پنل‌های من</div><div class="pcards" style="grid-template-columns:1fr 1fr;padding:6px 8px">%s</div>' % ''.join(panel_card(p) for p in u['panels'])
    out += '<div class="sec" style="padding:2px 6px"><div class="sec__h">خدمات من</div>%s</div>' % services_list()
    out += '<div class="sec" style="padding:2px 6px">%s%s</div>' % (coop_row(u), foot_rows())
    return out + '</div></div></div>'


# ----------------------------------------------------------------- variant ب
def panel_row(p):
    tag = '<span class="st st--pending">در حال بررسی</span>' if p['status'] == 'pending' else '<span class="cnt cnt--p">%s</span>' % p['note']
    return '<div class="it">%s<span class="it__l">%s</span>%s%s</div>' % (ic(p['icon']), p['name'], tag, ic('left', ' class="chev"'))


def top_b():
    return ('<div class="it">%s<span class="it__l">پیشخوان</span></div>'
            '<div class="it">%s<span class="it__l">خدمات من</span><span class="cnt">۵ بخش</span>%s</div>'
            '<div class="it">%s<span class="it__l">کیف پول</span></div>'
            '<div class="it">%s<span class="it__l">اعلان‌ها</span><span class="badge">۲</span></div>'
            % (ic('home'), ic('cal'), ic('left', ' class="chev"'), ic('wallet'), ic('bell')))


def pop_b(u):
    out = '<div class="pop">' + me(u) + '<div class="sec">%s</div>' % top_b()
    if u['panels']:
        out += '<div class="sec"><div class="sec__h">پنل‌های من</div>%s</div>' % ''.join(panel_row(p) for p in u['panels'])
    out += '<div class="sec">%s%s</div>' % (coop_row(u), foot_rows())
    return out + '</div>'


def mob_b(u):
    out = ('<div class="phone"><div class="phone__in"><div class="full">'
           '<div class="p-bar"><span class="p-ic">%s</span><b style="color:var(--ink);font-size:13.5px">حساب من</b><span style="width:36px"></span></div>'
           % ic('left', ' style="transform:rotate(180deg)"'))
    out += me(u) + '<div class="sec" style="padding:4px 6px">%s</div>' % top_b()
    if u['panels']:
        out += '<div class="sec" style="padding:4px 6px"><div class="sec__h">پنل‌های من</div>%s</div>' % ''.join(panel_row(p) for p in u['panels'])
    out += '<div class="sec" style="padding:4px 6px">%s%s</div>' % (coop_row(u), foot_rows())
    return out + '</div></div></div>'


# ----------------------------------------------------------------- «همکاری با مدیار» page (same in both)
def coop_page():
    roles = [
        (SPEC, 'برای پزشکان و متخصصانی که نوبت آنلاین می‌دهند', 'none'),
        (NURSE, 'خدمات پرستاری در منزل در منطقهٔ خودتان', 'pending'),
        (AFF, 'بیمار معرفی کنید و پورسانت بگیرید', 'none'),
    ]
    out = '<div class="coop"><h3>همکاری با مدیار</h3><p class="sub">نقش‌هایی که هنوز ندارید از اینجا درخواست می‌شوند. (نمونه: مریم احمدی)</p>'
    for r, desc, st in roles:
        title = r['name'].replace('پنل ', '').replace('طرح همکاران', 'معرف (طرح همکاران)')
        if st == 'pending':
            tag, btn = '<span class="st st--pending">در حال بررسی</span>', '<div class="role__btn role__btn--muted">مشاهدهٔ وضعیت درخواست</div>'
        else:
            tag, btn = '<span class="st st--no">ندارید</span>', '<div class="role__btn">درخواست %s</div>' % title
        out += ('<div class="role"><div class="role__top"><div class="role__i">%s</div><div class="role__t"><b>%s</b><small>%s</small></div>%s</div>%s</div>'
                % (ic(r['icon']), title, desc, tag, btn))
    out += ('<div class="legend">'
            '<div><span class="st st--no">ندارید</span> دکمهٔ «درخواست»</div>'
            '<div><span class="st st--pending">در حال بررسی</span> در «پنل‌های من» هم دیده می‌شود</div>'
            '<div><span class="st st--ok">تأییدشده</span> از این صفحه برداشته می‌شود و به «پنل‌های من» می‌رود</div>'
            '<div><span class="st st--bad">رد شد</span> دلیل + «درخواست دوباره»</div>'
            '<div><span class="st st--bad">تعلیق</span> پنل قفل؛ «تماس با پشتیبانی»</div>'
            '</div></div>')
    return out


def page(variant):
    if variant == 'a':
        title, desc, pop, mob = ('۲-الف — پنل‌ها بالا، خدمات زیرش: در همهٔ حالت‌ها',
                                 'هر ستون یک کاربر واقعی؛ بخش «پنل‌های من» فقط وقتی دیده می‌شود که چیزی در آن باشد.', pop_a, mob_a)
        foot = [
            ('ok', 'check', 'بدون پنل', 'منو کاملاً شکل یک بیمار عادی است؛ «پنل‌های من» اصلاً نمایش داده نمی‌شود و «همکاری با مدیار» یک خط توضیح دارد.'),
            ('p', 'user', 'در حال بررسی', 'کارت نقطه‌چین نارنجی در «پنل‌های من»؛ با زدنش صفحهٔ وضعیت درخواست باز می‌شود (نه پنل).'),
            ('warn', 'alert', 'نقش‌های نداشته', 'هیچ دکمهٔ «درخواست پنل ...» در منو نیست؛ همه در صفحهٔ «همکاری با مدیار» (ستون ۴).'),
        ]
        num = '۲-الف'
    else:
        title, desc, pop, mob = ('۲-ب — فهرست کوتاه + زیرمنوی هر پنل: در همهٔ حالت‌ها',
                                 'هر ستون یک کاربر واقعی؛ هر پنل یک ردیف فلش‌دار است و بخش‌هایش در زیرمنو/صفحهٔ بعد.', pop_b, mob_b)
        foot = [
            ('ok', 'check', 'بدون پنل', 'فهرست ۷ ردیفی؛ گروه «پنل‌های من» حذف می‌شود و چیزی جای خالی‌اش نمی‌ماند.'),
            ('p', 'user', 'در حال بررسی', 'ردیف پنل با برچسب «در حال بررسی»؛ فلش به صفحهٔ وضعیت درخواست می‌رود، نه زیرمنوی پنل.'),
            ('warn', 'alert', 'نقش‌های نداشته', 'هیچ دکمهٔ «درخواست پنل ...» در منو نیست؛ همه در صفحهٔ «همکاری با مدیار» (ستون ۴).'),
        ]
        num = '۲-ب'
    cols = ''
    for u in USERS:
        cols += ('<div class="state"><div class="state__h"><div class="state__n">%s</div><div class="state__t"><b>%s — %s</b><small>%s</small></div></div>'
                 '<div class="lbl"><span class="dot"></span>منوی بالای سایت (دسکتاپ)</div>%s'
                 '<div class="lbl"><span class="dot"></span>موبایل (بعد از زدن دکمهٔ حساب)</div>%s</div>'
                 % (u['n'], u['title'], u['name'], u['sub'], pop(u), mob(u)))
    cols += ('<div class="state"><div class="state__h"><div class="state__n">۴</div><div class="state__t"><b>صفحهٔ «همکاری با مدیار»</b>'
             '<small>جای همهٔ نقش‌هایی که کاربر ندارد (دسکتاپ و موبایل یکی)</small></div></div>%s</div>' % coop_page())
    notes = ''.join('<div class="note note--%s"><div class="note__i">%s</div><div><b>%s</b><span>%s</span></div></div>' % (k, ic(i), b, s) for k, i, b, s in foot)
    return ('<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>%s</title>'
            '<link rel="stylesheet" href="../base.css"><link rel="stylesheet" href="states.css"></head><body>%s'
            '<div class="head"><div class="head__l"><div class="num">%s</div><div><h1>%s</h1><p>%s</p></div></div></div>'
            '<div class="grid4">%s</div><div class="foot">%s</div></body></html>') % (num, ICONS, num, title.split(' — ')[1] if ' — ' in title else title, desc, cols, notes)


for v, name in (('a', '2a-states'), ('b', '2b-states')):
    io.open(os.path.join(HERE, name + '.html'), 'w', encoding='utf-8').write(page(v))
print('ok')
