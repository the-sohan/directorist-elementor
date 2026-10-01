#!/usr/bin/env python3
"""Disposable Elementor mixed native page browser Save/reopen and listing render proof."""

import base64
import json
import os
import shutil
import subprocess
import sys
from pathlib import Path


if len(sys.argv) != 2 or sys.argv[1] not in ('elementor-pro', 'pro-elements'):
    raise SystemExit('Usage: mixed-native-browser-run.py elementor-pro|pro-elements')

PROVIDER = sys.argv[1]
PAIRED = Path(__file__).resolve().parents[2]
AI = PAIRED.parent / 'directorist-ai-phase5-integration'
PRIVATE = AI / '.qa/publication'
AUTH = PRIVATE / 'p5-elementor-mixed-auth.json'
STATE = PRIVATE / 'p5-elementor-mixed-native.json'
ROUTER = PRIVATE / 'p5-elementor-mixed-router.php'
SERVER = 'dai-p5-elementor-mixed-http'
PAGINATION_SOURCE = PAIRED / 'inc/elementor-v4/widgets/loop/ListingsPaginationWidget.php'
PAGINATION_QA = AI / '.qa/integration/wp71/wp-content/plugins/directorist-elementor/inc/elementor-v4/widgets/loop/ListingsPaginationWidget.php'
ORIGIN = 'http://127.0.0.1:8105'
ENV = {**os.environ, 'AGENT_BROWSER_SESSION': 'p5-elementor-mixed-native'}
BASE = ['docker', 'compose', '-p', 'dai-p5-final', '-f', 'tests/integration/compose.yml', '--env-file', '.qa/integration/docker.env', 'run', '--rm', '--volume', f'{PAIRED}:/paired-source:ro', 'wp82']


def wp(source, skip=False):
    command = BASE + (['--skip-plugins=directorist-ai-pro'] if skip else []) + ['eval-file', '-']
    result = subprocess.run(command, input=source, text=True, capture_output=True, cwd=AI, timeout=90)
    if result.returncode:
        raise RuntimeError('Private WordPress QA call failed: ' + result.stderr[-900:])
    return json.loads(result.stdout.splitlines()[-1])


def fixture(mode):
    result = subprocess.run(BASE + ['eval-file', '/paired-source/tests/mixed-native-conformance.php', mode], text=True, capture_output=True, cwd=AI, timeout=90)
    if result.returncode:
        raise RuntimeError(f'Mixed fixture {mode} failed: ' + result.stderr[-1300:])
    return json.loads(result.stdout.splitlines()[-1])


def browser(*args, script=None):
    result = subprocess.run(['agent-browser', *args], input=script, text=True, capture_output=True, env=ENV, cwd=AI, timeout=90)
    if result.returncode:
        raise RuntimeError((result.stderr or result.stdout)[-1200:])
    return result.stdout


def evaluate(script):
    result = json.loads(browser('eval', '--json', '--stdin', script=script))
    if not result['success']:
        raise RuntimeError(str(result['error']))
    return result['data']['result']


def encoded(value):
    return base64.b64encode(json.dumps(value).encode()).decode()


if any(path.exists() for path in (AUTH, STATE, ROUTER)) or subprocess.run(['docker', 'container', 'inspect', SERVER], capture_output=True).returncode == 0:
    raise RuntimeError('Existing owned Elementor mixed QA state needs inspection.')

before = wp('<?php $k=Elementor\\Plugin::instance()->kits_manager->get_active_id();WP_CLI::line(wp_json_encode(["home"=>get_option("home"),"siteurl"=>get_option("siteurl"),"plugins"=>get_option("active_plugins",[]),"theme"=>get_stylesheet(),"theme_version"=>wp_get_theme()->get("Version"),"kit_id"=>$k,"kit_settings_exists"=>metadata_exists("post",$k,"_elementor_page_settings"),"kit_settings"=>get_post_meta($k,"_elementor_page_settings",true)]));', skip=True)
if not str(before['home']).endswith('.invalid') or not str(before['siteurl']).endswith('.invalid'):
    raise RuntimeError('Private QA site is not at its isolated baseline URL.')

token = None
started = False
prepared = None
pagination_before = None
kit_changed = False
try:
    pagination_before = PAGINATION_QA.read_bytes()
    shutil.copyfile(PAGINATION_SOURCE, PAGINATION_QA)
    if not str(before['kit_id']).isdecimal() or int(before['kit_id']) < 1:
        raise RuntimeError('Elementor active kit is unavailable.')
    wp('<?php $k=' + str(before['kit_id']) + ';$s=get_post_meta($k,"_elementor_page_settings",true);$s=is_array($s)?$s:[];$s["active_breakpoints"]=["viewport_mobile","viewport_mobile_extra","viewport_tablet"];update_post_meta($k,"_elementor_page_settings",$s);WP_CLI::line(wp_json_encode(["configured"=>true]));', skip=True)
    kit_changed = True
    active = wp('<?php WP_CLI::line(wp_json_encode(["active"=>array_keys(Elementor\\Plugin::instance()->breakpoints->get_active_breakpoints()),"experiment"=>Elementor\\Plugin::instance()->experiments->is_feature_active("additional_custom_breakpoints")]));', skip=True)
    if not active['experiment'] or 'mobile_extra' not in active['active']:
        raise RuntimeError('Native Elementor custom breakpoint did not activate.')
    provider_plugin = PROVIDER + '/' + ('elementor-pro.php' if PROVIDER == 'elementor-pro' else 'pro-elements.php')
    wp('<?php $p=array_values(array_filter(get_option("active_plugins",[]),static fn($x)=>!in_array($x,["elementor-pro/elementor-pro.php","pro-elements/pro-elements.php"],true)));$p[]="' + provider_plugin + '";update_option("active_plugins",array_values(array_unique($p)));WP_CLI::line(wp_json_encode(["provider"=>"' + PROVIDER + '"]));', skip=True)
    prepared = fixture('setup')
    wp('<?php update_option("home","' + ORIGIN + '");update_option("siteurl","' + ORIGIN + '");WP_CLI::line(wp_json_encode(["applied"=>true]));', skip=True)
    auth = wp('<?php $e=time()+3600;$t=WP_Session_Tokens::get_instance(1)->create($e);WP_CLI::line(wp_json_encode(["token"=>$t,"expires"=>$e,"cookies"=>[["name"=>AUTH_COOKIE,"value"=>wp_generate_auth_cookie(1,$e,"auth",$t)],["name"=>LOGGED_IN_COOKIE,"value"=>wp_generate_auth_cookie(1,$e,"logged_in",$t)]]]));', skip=True)
    token = auth['token']
    AUTH.write_text(json.dumps({'cookies': [{**cookie, 'domain': '127.0.0.1', 'path': '/', 'expires': auth['expires'], 'httpOnly': True, 'secure': False, 'sameSite': 'Lax'} for cookie in auth['cookies']], 'origins': []}))
    AUTH.chmod(0o600)
    ROUTER.write_text('<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH);$f=realpath($_SERVER["DOCUMENT_ROOT"].$p);if($f&&is_file($f)&&str_starts_with($f,$_SERVER["DOCUMENT_ROOT"]."/")){return false;}require $_SERVER["DOCUMENT_ROOT"]."/index.php";')
    command = BASE[:-1] + ['-e', 'PHP_CLI_SERVER_WORKERS=4', '-d', '--name', SERVER, '-p', '127.0.0.1:8105:8080', '--entrypoint', 'php', 'wp82', '-d', 'memory_limit=512M', '-S', '0.0.0.0:8080', '-t', '/repo/.qa/integration/wp71', '/repo/.qa/publication/p5-elementor-mixed-router.php']
    subprocess.run(command, cwd=AI, capture_output=True, text=True, check=True, timeout=90)
    started = True
    browser('--state', str(AUTH), 'open', ORIGIN + '/wp-admin/')
    draft = prepared['draft_id']
    editor_url = f'{ORIGIN}/wp-admin/post.php?post={draft}&action=elementor'
    try:
        browser('open', editor_url)
    except RuntimeError as error:
        if 'Operation timed out' not in str(error) or evaluate('location.href') != editor_url:
            raise
    ready = "window.elementor && window.$e && typeof $e.run==='function' && elementor.elements?.toJSON()?.[0]?.id==='rootmix1'"
    for attempt in range(2):
        try:
            browser('wait', '--fn', ready)
            break
        except RuntimeError:
            if attempt:
                diagnostic = evaluate("({url:location.href,ready:document.readyState,editor:!!window.elementor,command:!!window.$e,loading:document.querySelector('#elementor-loading')?.innerText?.slice(0,100)||''})")
                raise RuntimeError(f'Native Elementor editor did not initialize: {diagnostic}')
            browser('reload')
    capture = "(() => {const t=elementor.elements.toJSON(),l=t[0]?.elements?.[1],c=l?.elements?.[4];return {root:t[0]?.elType,heading:t[0]?.elements?.[0]?.settings?.title,loop:l?.elType,children:l?.elements?.map(x=>x.widgetType||x.elType),card:c?.elements?.map(x=>x.widgetType),active:c?.settings?.active_template_key,history:elementor.documents.getCurrent().history.getItems().length};})()"
    first = evaluate(capture)
    assert first['root'] == 'container' and first['loop'] == 'directorist_listings_loop', first
    assert first['children'] == ['directorist_search_directory_types', 'directorist_listings_search', 'directorist_listings_filters', 'directorist_listings_header', 'directorist_listing_card_template', 'directorist_listings_pagination'], first
    assert first['card'] == ['directorist_listing_card_title', 'directorist_listing_card_custom_text', 'directorist_listing_card_excerpt'], first
    evaluate("$e.run('document/save/draft')")
    readback = fixture('readback')
    assert readback['source_preserved'] and readback['hidden_preserved'], readback
    assert 'mobile_extra' in readback['breakpoints'], readback
    browser('reload')
    browser('wait', '--fn', ready)
    reopened = evaluate(capture)
    assert reopened['children'] == first['children'] and reopened['card'] == first['card'] and reopened['active'] == first['active'], reopened
    frontend = f'{ORIGIN}/?page_id={draft}&preview=true'
    browser('open', frontend)
    browser('wait', '--fn', "document.readyState==='complete' && document.body?.innerText?.includes('P5 Native A1')")
    browser('set', 'viewport', '1440', '900')
    desktop = evaluate("(() => {const h=document.body.innerText,n=document.querySelector('.elementor-element-headmix1 .elementor-heading-title');return {title:h.includes('P5 Mixed Native Archive'),a1:h.includes('P5 Native A1'),a2:h.includes('P5 Native A2'),a3:h.includes('P5 Native A3'),b1:h.includes('P5 Native B1'),fact1:h.includes('A1-FACT'),fact2:h.includes('A2-FACT'),page2:!!document.querySelector('[data-max-pages=\"2\"]'),search:!!document.querySelector('.directorist-search-form,.directorist-elementor-search-form'),search_inputs:[...document.querySelectorAll('.directorist-elementor-listings-search input')].map(x=>({type:x.type,name:x.name})),filters:!!document.querySelector('.directorist-elementor-listings-filters,.directorist-filter-btn,.directorist-search-form__box'),text_align:n?getComputedStyle(n).textAlign:null,scrollWidth:document.documentElement.scrollWidth};})()")
    assert desktop['title'] and desktop['a1'] and desktop['a2'] and not desktop['a3'] and not desktop['b1'] and desktop['fact1'] and desktop['fact2'] and desktop['page2'] and any(item['type'] in ('search', 'text') for item in desktop['search_inputs']), desktop
    navigation = evaluate("(() => ({listing_links:[...document.querySelectorAll('a[href]')].filter(x=>x.textContent.includes('P5 Native A')).map(x=>({text:x.textContent.trim(),href:x.href})),pagination_links:[...document.querySelectorAll('.directorist-pagination a[href]')].map(x=>({text:x.textContent.trim(),href:x.href}))}))()")
    assert all(any(link['href'] == url for link in navigation['listing_links']) for url in readback['listing_a_urls'][:2]), navigation
    browser('screenshot', str(PRIVATE / 'elementor-mixed-desktop.png'))
    browser('set', 'viewport', '820', '900')
    custom = evaluate("(() => {const h=document.body.innerText,n=document.querySelector('.elementor-element-headmix1 .elementor-heading-title');return {a1:h.includes('P5 Native A1'),a2:h.includes('P5 Native A2'),fact1:h.includes('A1-FACT'),text_align:n?getComputedStyle(n).textAlign:null,viewport:innerWidth,scrollWidth:document.documentElement.scrollWidth};})()")
    assert custom['a1'] and custom['a2'] and custom['fact1'] and custom['viewport'] == 820 and custom['text_align'] in ('right', 'end'), custom
    browser('screenshot', str(PRIVATE / 'elementor-mixed-mobile-extra.png'))
    browser('set', 'viewport', '390', '844')
    mobile = evaluate("(() => {const h=document.body.innerText,n=document.querySelector('.elementor-element-headmix1 .elementor-heading-title');return {a1:h.includes('P5 Native A1'),a2:h.includes('P5 Native A2'),a3:h.includes('P5 Native A3'),b1:h.includes('P5 Native B1'),fact1:h.includes('A1-FACT'),fact2:h.includes('A2-FACT'),page2:!!document.querySelector('[data-max-pages=\"2\"]'),text_align:n?getComputedStyle(n).textAlign:null,viewport:innerWidth,scrollWidth:document.documentElement.scrollWidth};})()")
    assert mobile['a1'] and mobile['a2'] and not mobile['a3'] and not mobile['b1'] and mobile['fact1'] and mobile['fact2'] and mobile['page2'] and mobile['text_align'] == 'center', mobile
    browser('screenshot', str(PRIVATE / 'elementor-mixed-mobile.png'))
    browser('open', readback['source_url'])
    browser('wait', '--fn', "document.readyState==='complete' && document.body?.innerText?.includes('P5 Native A1')")
    published_links = evaluate("[...document.querySelectorAll('.directorist-pagination a[href]')].map(x=>({text:x.textContent.trim(),href:x.href,raw:x.getAttribute('href'),parent:x.closest('.directorist-elementor-listings-pagination')?.className||null}))")
    page_two = next((link['href'] for link in published_links if link['text'] == '2'), None)
    assert page_two and '#038;' not in page_two, published_links
    browser('open', page_two)
    browser('wait', '--fn', "document.readyState==='complete' && document.body?.innerText?.includes('P5 Native A3')")
    second = evaluate("(() => {const h=document.body.innerText;return {a1:h.includes('P5 Native A1'),a2:h.includes('P5 Native A2'),a3:h.includes('P5 Native A3'),b1:h.includes('P5 Native B1'),fact3:h.includes('A3-FACT'),current:document.querySelector('.directorist-elementor-listings-pagination')?.getAttribute('data-current-page')||null};})()")
    assert second['a3'] and second['fact3'] and not second['a1'] and not second['a2'] and not second['b1'] and second['current'] == '2', second
    print(json.dumps({'suite': 'Elementor mixed native page authoring browser', 'status': 'passed', 'provider': PROVIDER, 'wp': '7.1', 'php': '8.2.33', 'elementor': readback['elementor'], 'theme': readback['theme'], 'theme_version': readback['theme_version'], 'active_breakpoints': readback['breakpoints'], 'source_preserved': readback['source_preserved'], 'hidden_preserved': readback['hidden_preserved'], 'draft_changed_by_native_save': readback['draft_changed'], 'native_editor_reopened': True, 'desktop': desktop, 'mobile_extra': custom, 'mobile': mobile, 'published_page_two': second, 'listing_links_exact': True, 'listing_a_ids': readback['listing_a_ids'], 'listing_b_id_excluded': readback['listing_b_id']}))
finally:
    subprocess.run(['agent-browser', 'close'], env=ENV, capture_output=True)
    if started:
        subprocess.run(['docker', 'rm', '-f', SERVER], capture_output=True)
    failures = []
    def restore(action):
        try:
            action()
        except Exception as error:
            failures.append(str(error))
    if token:
        restore(lambda: wp('<?php WP_Session_Tokens::get_instance(1)->destroy(json_decode(base64_decode("' + encoded(token) + '")));WP_CLI::line(wp_json_encode(["revoked"=>true]));', skip=True))
    AUTH.unlink(missing_ok=True)
    if STATE.exists():
        restore(lambda: fixture('cleanup'))
    if kit_changed:
        old_settings = encoded(before['kit_settings'])
        old_existed = 'true' if before['kit_settings_exists'] else 'false'
        restore(lambda: wp('<?php $k=' + str(before['kit_id']) + ';$s=json_decode(base64_decode("' + old_settings + '"),true);if(' + old_existed + '){update_post_meta($k,"_elementor_page_settings",$s);}else{delete_post_meta($k,"_elementor_page_settings");}WP_CLI::line(wp_json_encode(["restored"=>true]));', skip=True))
    payload = encoded(before)
    restore(lambda: wp('<?php $s=json_decode(base64_decode("' + payload + '"),true);update_option("home",$s["home"]);update_option("siteurl",$s["siteurl"]);update_option("active_plugins",$s["plugins"]);if(get_stylesheet()!==$s["theme"])switch_theme($s["theme"]);WP_CLI::line(wp_json_encode(["restored"=>true]));', skip=True))
    ROUTER.unlink(missing_ok=True)
    if pagination_before is not None:
        PAGINATION_QA.write_bytes(pagination_before)
    if failures:
        raise RuntimeError('Mixed native QA cleanup needs review: ' + '; '.join(failures))
    print('Mixed native QA posts/terms, auth/server, URLs/plugins/theme restored.')
