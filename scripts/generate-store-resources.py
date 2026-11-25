#!/usr/bin/env python3
"""Generate local, unpublished Store resources from the maintained merchant drafts."""
import html,json,shutil,subprocess
from pathlib import Path
import markdown
root=Path(__file__).resolve().parents[1]
texts={
 'de-DE':('de','de','Bazaraki-Anzeigen in Shopware vorbereiten','Bereiten Sie Bazaraki-Anzeigen direkt in Shopware vor: Kategorien, Attribute, Produktauswahl und lokale Prüfungen. Evaluierungsfassung; die öffentliche XML-Freigabe steht aus.'),
 'en-GB':('en','en','Bazaraki listings for Shopware','Prepare Bazaraki listings in Shopware with category mapping, product selection and local validation. Evaluation build; official public XML import approval remains pending.'),
 'el-GR':('el','el','Αγγελίες Bazaraki στο Shopware','Προετοιμάστε αγγελίες Bazaraki στο Shopware με κατηγορίες, χαρακτηριστικά, επιλογή προϊόντων και τοπικό έλεγχο. Έκδοση αξιολόγησης· εκκρεμεί η επίσημη έγκριση δημόσιας εισαγωγής XML.'),
}
resources=root/'src/Resources/store';images=resources/'images'
images.mkdir(parents=True,exist_ok=True)
localized={}
for locale,(lang,suffix,title,short) in texts.items():
 assert 150<=len(short)<=185,(locale,len(short))
 assert len(title)<=50
 p=root/'store'/locale/'metadata.json';meta=json.loads(p.read_text());meta.update({'shortDescription':short,'metaTitle':title,'metaDescription':short});p.write_text(json.dumps(meta,ensure_ascii=False,indent=2)+'\n')
 for stem,source in [('description',root/'store'/locale/'listing.md'),('configuration',root/'docs/merchant'/locale/'guide.md')]:
  body=markdown.markdown(source.read_text(),extensions=['tables','fenced_code'])
  (resources/f'{stem}.{suffix}.html').write_text(f'<!doctype html>\n<html lang="{lang}"><head><meta charset="utf-8"><title>{html.escape(title)}</title></head><body>\n{body}\n</body></html>\n')
 for stem in ['mapping','listings']:
  source=root/f'store/assets/screenshots/{stem}-{locale}.png'
  if source.exists():shutil.copyfile(source,images/source.name)
 localized[suffix]=meta
subprocess.run(['rsvg-convert','--width','256','--height','256',str(root/'store/assets/plugin-icon.svg'),'--output',str(root/'src/Resources/config/plugin.png')],check=True)
shutil.copyfile(root/'src/Resources/config/plugin.png',root/'store/assets/plugin-icon.png')
# Use only fields supported by the official CLI 0.21 schema. Labels/short descriptions
# remain in composer.json and the explicit locale metadata rather than ignored YAML keys.
store={'availabilities':['German','International'],'default_locale':'de_DE','localizations':['de_DE','en_GB','el_GR'],'type':'extension','icon':'src/Resources/config/plugin.png','automatic_bugfix_version_compatibility':False,'meta_title':{},'meta_description':{},'description':{},'installation_manual':{},'tags':{},'videos':{},'highlights':{},'features':{},'faq':{},'image_directory':'src/Resources/store/images'}
for suffix in ['de','en']:
 m=localized[suffix];store['meta_title'][suffix]=m['metaTitle'];store['meta_description'][suffix]=m['metaDescription'];store['description'][suffix]=f'file:src/Resources/store/description.{suffix}.html';store['installation_manual'][suffix]=f'file:src/Resources/store/configuration.{suffix}.html';store['tags'][suffix]=m['keywords'];store['videos'][suffix]=[];store['highlights'][suffix]=m['highlights'];store['features'][suffix]=m['highlights'];store['faq'][suffix]=[{'question':'Ist diese Fassung produktiv freigegeben?' if suffix=='de' else 'Is this build approved for production?','answer':'Nein. Betreiberfreigaben und offizielle Import-/IAP-Tests stehen aus.' if suffix=='de' else 'No. Operator permissions and official import/IAP tests remain pending.'}]
config={'compatibility_date':'2026-11-25','validation':{'php_version':'8.4','store_compliance':True},'store':store,'build':{'zip':{'composer':{'enabled':False},'assets':{'enabled':True,'enable_asset_caching':True,'enable_es_build_for_admin':False,'enable_es_build_for_storefront':False,'disable_sass':False,'npm_strict':False}}}}
# JSON is valid YAML 1.2 and avoids an additional generator dependency.
(root/'.shopware-extension.yml').write_text(json.dumps(config,ensure_ascii=False,indent=2)+'\n')
print('Generated DE/EN/EL local HTML, 256px icon, real screenshots and official CLI validation settings; no upload.')
