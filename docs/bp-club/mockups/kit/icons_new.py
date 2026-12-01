# New icons for the club, drawn in the nursing icon style: 24×24, stroke 1.8, round caps/joins, no fill.
# The same paths go into medyar-nursing-services/public/views/partials/icons.php (mns_icon) when built.
NEW = {
    'bp-monitor':   ('فشارسنج', '<rect x="2.5" y="4" width="12" height="10" rx="2"/><path d="M5.5 8h6M5.5 11h3.5"/><path d="M14.5 9h2a3 3 0 0 1 3 3v1.5"/><rect x="15.5" y="13.5" width="6" height="6.5" rx="2"/><path d="M8.5 14v3.5a2.5 2.5 0 0 0 2.5 2.5h4.5"/>'),
    'arm-cuff':     ('فشار دست', '<path d="M9 2.5V9M15 2.5V9M9 15v6.5M15 15v6.5"/><rect x="6.5" y="9" width="11" height="6" rx="1.6"/><path d="M17.5 12h2a1.5 1.5 0 0 1 1.5 1.5V16"/><path d="M9.5 12h3"/>'),
    'pulse-heart':  ('ضربان قلب', '<path d="M20.8 8.7a5 5 0 0 0-8.8-3.3 5 5 0 0 0-8.8 3.3c0 5.4 8.8 11.3 8.8 11.3s8.8-5.9 8.8-11.3z"/><path d="M3.8 12h3.7l1.6-3 2.8 6 1.6-3h6.7"/>'),
    'rx':           ('نسخه', '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4"/><path d="M9 10h2.4a1.7 1.7 0 0 1 0 3.4H9V10zm0 3.4V17"/><path d="M11.2 13.4l3 3.6"/><path d="M14.2 13.6l-2 3.2"/>'),
    'stethoscope':  ('پزشک', '<path d="M5 3H4v5a4.5 4.5 0 0 0 9 0V3h-1"/><path d="M8.5 12.5v2.5a5 5 0 0 0 10 0v-2"/><circle cx="18.5" cy="11" r="2"/>'),
    'link-invite':  ('لینک دعوت', '<path d="M10 14a4 4 0 0 0 5.66 0l2.83-2.83a4 4 0 0 0-5.66-5.66l-.9.9"/><path d="M14 10a4 4 0 0 0-5.66 0L5.5 12.83a4 4 0 0 0 5.66 5.66l.9-.9"/><path d="M19 16v5M16.5 18.5h5"/>'),
    'sms-quota':    ('سقف پیامک', '<path d="M4 4.5h16v11H10l-6 4.5z"/><path d="M8 8.5h8"/><path d="M8 11.5h4"/><path d="M14.5 11.5h1.5"/>'),
    'chart-trend':  ('نمودار', '<path d="M3.5 3.5v17h17"/><path d="M7 15l3.5-4 3 2.5L19 7"/><path d="M15.5 7H19v3.5"/>'),
    'slot-done':    ('نوبت ثبت‌شده', '<circle cx="11" cy="12" r="8"/><path d="M11 8v4l2.5 2"/><path d="M16 19l2 2 3.5-4"/>'),
    'slot-missed':  ('نوبت ثبت‌نشده', '<circle cx="12" cy="12" r="8.5" stroke-dasharray="2.2 3"/><path d="M12 8v4.5"/><path d="M12 16h.01"/>'),
    'start-phase':  ('شروع پایش', '<circle cx="12" cy="12" r="9"/><path d="M10 8.5v7l5.5-3.5z"/>'),
    'pill-bottle':  ('دارو', '<rect x="6" y="3" width="12" height="4" rx="1.2"/><path d="M7 7h10v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2z"/><path d="M10 13.5h4M12 11.5v4"/>'),
    'glucose':      ('قند خون', '<rect x="4.5" y="3" width="11" height="18" rx="3"/><rect x="7.5" y="6" width="5" height="4.5" rx="1"/><path d="M10 14.5v3"/><path d="M19 9c1.2 1.5 2 2.7 2 3.6a2 2 0 0 1-4 0c0-.9.8-2.1 2-3.6z"/>'),
    'lipid':        ('چربی خون', '<path d="M12 3c3.5 4.2 6 7.6 6 10.5a6 6 0 0 1-12 0C6 10.6 8.5 7.2 12 3z"/><path d="M9.2 14h5.6M10.2 17h3.6"/>'),
    'club-card':    ('کارت باشگاه', '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><circle cx="8.5" cy="11" r="2.2"/><path d="M5.3 16.2c.6-1.6 1.8-2.5 3.2-2.5s2.6.9 3.2 2.5"/><path d="M14.5 10h4M14.5 13h3"/>'),
    'doc-share':    ('سهم پزشک', '<path d="M3 7.5h14.5a3 3 0 0 1 3 3V17a3 3 0 0 1-3 3H3z"/><path d="M3 7.5l11-4V7.5"/><path d="M15 13.8h2.5"/><path d="M3 11h4"/>'),
    'home-measure': ('پایش در منزل', '<path d="M3 11 12 3.5 21 11"/><path d="M5 9.5V20h14V9.5"/><path d="M9.5 20v-4.2a2.5 2.5 0 0 1 5 0V20"/><path d="M8 12.5h1.4l.9-1.6 1.6 3.2.9-1.6H16"/>'),
}


def svg(path, size=24, cls='mns-icon'):
    return ('<svg class="%s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            'stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>' % (cls, path))
