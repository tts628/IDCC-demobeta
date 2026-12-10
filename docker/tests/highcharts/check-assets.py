#!/usr/bin/env python3
"""Check application Highcharts references without contacting any CDN or database."""
from pathlib import Path
from html.parser import HTMLParser
import os

ROOT=Path(__file__).resolve().parents[3]
BUNDLE='/common/IDCC_plugin/highcharts-idcc.js?v=8.1.2-idcc1'
class Scripts(HTMLParser):
    def __init__(self):
        super().__init__();self.scripts=[]
    def handle_starttag(self,tag,attrs):
        if tag.lower()=='script':
            attributes=dict(attrs)
            if attributes.get('src'):self.scripts.append(attributes)

count=0
for start in [ROOT/'Home',ROOT/'Login',ROOT/'bootstrap']:
    for folder,dirs,files in os.walk(start):
        dirs[:]=[d for d in dirs if not d.startswith('.') and d not in {'vendor','node_modules','assets','electricity_demo_files'}]
        for filename in files:
            if not filename.endswith(('.php','.html')):continue
            path=Path(folder)/filename;parser=Scripts();parser.feed(path.read_text(encoding='utf-8-sig',errors='replace'))
            scripts=[a for a in parser.scripts if 'highcharts' in a['src'].lower()]
            if not scripts:continue
            bundles=[a for a in scripts if a['src']==BUNDLE]
            assert len(bundles)==1, f'{path}: expected one shared chart bundle'
            assert bundles[0].get('data-idcc-exporting') in {'true','false'},f'{path}: export menu preference missing'
            assert all(a['src']==BUNDLE or a['src']=='/common/IDCC_plugin/deprecated/highcharts/themes/high-contrast-light.js' for a in scripts), f'{path}: unpinned or separate chart asset'
            count+=1
assert count>0,'No chart pages were checked'
assert (ROOT/'common/IDCC_plugin/highcharts-idcc.js').is_file()
print(f'PASS: {count} application chart pages use the local matching bundle once')
