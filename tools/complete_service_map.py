"""Complete the bundled map with independent-city polygons from the pinned source."""
import concurrent.futures
import json
import os
from pathlib import Path
import re
import sys
import unicodedata
import urllib.request

sys.path.insert(0, str(Path(os.environ['TEMP']) / 'ayoo-service-map-geo'))
from shapely import make_valid
from shapely.geometry import mapping, shape
from shapely.ops import unary_union

root = Path(__file__).resolve().parents[1] / 'database' / 'service-map'
index = json.loads((root / 'index.json').read_text(encoding='utf-8'))
preview = json.loads((root / 'preview.geojson').read_text(encoding='utf-8'))
catalog = json.loads((root.parent / 'philippine_cities_catalog.json').read_text(encoding='utf-8'))['cities']

def key(value):
    value = re.sub(r'\b(city of|city)\b', '', value.lower())
    return re.sub(r'[^a-z0-9]', '', unicodedata.normalize('NFKD', value).encode('ascii', 'ignore').decode())

missing = []
for city in catalog:
    if city['code'] in index:
        continue
    found = next((area for area in index.values() if key(area['name']) == key(city['name']) and
                  (not city['province'] or key(area['province']) == key(city['province']))), None)
    if found:
        old, new = found['code'], city['code']
        (root / 'full' / f'{new}.json').write_bytes((root / 'full' / f'{old}.json').read_bytes())
        index.pop(old)
        found.update(code=new, name=city['name'], region=city['region'])
        index[new] = found
        for feature in preview['features']:
            if feature['properties']['code'] == old:
                feature['id'] = new
                feature['properties'].update(code=new, name=city['name'], region=city['region'])
    else:
        missing.append(city)

base = 'https://raw.githubusercontent.com/faeldon/philippines-json-maps/8eeead560246863c8c820c31ca6fbca81a279477/'
def fetch(city):
    source_code = '0630200000' if city['code'] == '1830200000' else city['code']
    path = f'2023/geojson/municities/hires/bgysubmuns-municity-{int(source_code)}.0.1.json'
    data = json.load(urllib.request.urlopen(base + path, timeout=30))
    geometry = unary_union([make_valid(shape(feature['geometry'])) for feature in data['features'] if feature.get('geometry')])
    if geometry.geom_type == 'GeometryCollection':
        geometry = unary_union([part for part in geometry.geoms if part.geom_type in ['Polygon', 'MultiPolygon']])
    if geometry.geom_type not in ['Polygon', 'MultiPolygon']:
        raise ValueError('Invalid geometry for ' + city['name'])
    return city, geometry

with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
    for city, geometry in pool.map(fetch, missing):
        code = city['code']
        properties = {**city, 'kind': 'City'}
        index[code] = {**properties, 'bbox': list(geometry.bounds)}
        (root / 'full' / f'{code}.json').write_text(json.dumps(mapping(geometry), separators=(',', ':')), encoding='utf-8')
        preview['features'].append({'type': 'Feature', 'id': code, 'properties': properties,
                                    'geometry': mapping(geometry.simplify(.001, preserve_topology=True))})
        print('Added ' + city['name'], flush=True)

(root / 'index.json').write_text(json.dumps(index, ensure_ascii=False, separators=(',', ':')), encoding='utf-8')
(root / 'preview.geojson').write_text(json.dumps(preview, ensure_ascii=False, separators=(',', ':')), encoding='utf-8')
print(f'Complete: {len(index)} selectable areas', flush=True)
