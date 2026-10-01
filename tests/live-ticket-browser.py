#!/usr/bin/env python3
"""Real reviewed ticket through Elementor native history, Save, and readback."""
import base64
import json
import os
import shutil
import subprocess
import tempfile
from pathlib import Path

ROOT = Path('/Users/dev/Documents/www/dirwp7/.worktrees/directorist-ai-phase5-integration')
ORIGIN = 'http://127.0.0.1:8099'
SERVER = 'dai-p5-el-live-ticket'
SESSION = 'p5-el-live-ticket'
BASE = ['docker', 'compose', '--env-file', '.qa/integration/docker.env', '-p', 'dai-p5-final', '-f', 'tests/integration/compose.yml', 'run', '--rm']
ENV = {**os.environ, 'AGENT_BROWSER_SESSION': SESSION}
auth_file = None
server_started = False
page = None
terms = []
original = None
token = None
stage = None
ai_staged = False
qa_flag_staged = False
AI_PLUGIN = ROOT / '.qa/integration/wp71/wp-content/plugins/directorist-ai-pro'
AI_BACKUP = ROOT / '.qa/integration/wp71/wp-content/directorist-ai-pro-live-original'
QA_FLAG = ROOT / '.qa/integration/wp71/wp-content/mu-plugins/dai-el-live-qa.php'


def wp(*args, entry=None):
    command = BASE + (['--entrypoint', entry] if entry else []) + ['wp82', *args]
    result = subprocess.run(command, cwd=ROOT, capture_output=True, text=True, timeout=90)
    if result.returncode:
        raise RuntimeError('Isolated Elementor WP-CLI action failed: ' + result.stderr[-1600:])
    return result.stdout.strip()


def evaluate(script):
    result = subprocess.run(['agent-browser', 'eval', '--json', '--stdin'], input=script, env=ENV, capture_output=True, text=True, timeout=65)
    if result.returncode:
        raise RuntimeError('Native browser evaluation failed: ' + (result.stderr or result.stdout)[-1500:])
    output = json.loads(result.stdout)
    if not output['success']:
        raise RuntimeError('Native browser evaluation rejected.')
    return output['data']['result']


def browser(*args):
    result = subprocess.run(['agent-browser', *args], env=ENV, capture_output=True, text=True, timeout=65)
    if result.returncode:
        raise RuntimeError('Native browser command failed: ' + result.stderr[-1500:])
    return result.stdout


def wait_editor():
    ready = 'window.elementor && elementor.elements && elementor.elements.length === 3 && window.$e && typeof $e.run === "function"'
    for attempt in range(2):
        try:
            browser('wait', '--fn', ready)
            return
        except RuntimeError:
            if attempt == 0:
                browser('reload')
            else:
                diagnostic = evaluate('({url:location.href,title:document.title,body:document.body.innerText.slice(0,600),elements:window.elementor?.elements?.length||0,ready:document.readyState,ajax:window.jQuery?.active||0,iframe:document.querySelector("#elementor-preview-iframe")?.getAttribute("src")?.split("?")[0]||null,resources:performance.getEntriesByType("resource").slice(-12).map(x=>({path:new URL(x.name).pathname,duration:Math.round(x.duration)}))})')
                diagnostic['errors'] = browser('errors')[-1500:]
                diagnostic['console'] = browser('console')[-1500:]
                raise RuntimeError(f'Native Elementor editor did not become ready: {diagnostic}')


def json_wp(code):
    return json.loads(wp('eval', code))


def first_diff(left, right, path='tree'):
    if type(left) is not type(right):
        return f'{path}: {type(left).__name__} vs {type(right).__name__}'
    if isinstance(left, dict):
        if left.keys() != right.keys():
            missing = sorted(set(left) ^ set(right))[:6]
            return f'{path}: keys differ {[(key, repr(left.get(key))[:50], repr(right.get(key))[:50]) for key in missing]}'
        for key in left:
            result = first_diff(left[key], right[key], path + '.' + str(key))
            if result:
                return result
    elif isinstance(left, list):
        if len(left) != len(right):
            return f'{path}: list lengths {len(left)} vs {len(right)}'
        for index, pair in enumerate(zip(left, right)):
            result = first_diff(pair[0], pair[1], path + '[' + str(index) + ']')
            if result:
                return result
    elif left != right:
        return f'{path}: value differs ({str(left)[:70]!r} vs {str(right)[:70]!r})'
    return None


def normalized_tree(tree, saved):
    result = []
    for original, persisted in zip(tree, saved):
        element = dict(original)
        if 'isLocked' not in persisted and element.get('isLocked') is False:
            element.pop('isLocked')
        if 'isInner' not in persisted and element.get('isInner') is False:
            element.pop('isInner')
        if 'interactions' not in persisted and element.get('interactions') == {}:
            element.pop('interactions')
        element['elements'] = normalized_tree(element['elements'], persisted['elements'])
        result.append(element)
    return result


try:
    if QA_FLAG.exists():
        raise RuntimeError('Owned Elementor live QA switch already exists.')
    QA_FLAG.write_text('''<?php
define( 'DIRECTORIST_AI_ELEMENTOR_SCOPED_LIVE_QA', true );
''')
    qa_flag_staged = True
    if not AI_PLUGIN.is_symlink() or os.readlink(AI_PLUGIN) != '/repo' or AI_BACKUP.exists():
        raise RuntimeError('QA AI plugin is not the expected owned symlink.')
    AI_PLUGIN.rename(AI_BACKUP)
    AI_PLUGIN.mkdir()
    shutil.copy2(ROOT / 'directorist-ai-pro.php', AI_PLUGIN / 'directorist-ai-pro.php')
    for part in ('inc', 'apps', 'vendor'):
        (AI_PLUGIN / part).symlink_to('/repo/' + part)
    ai_staged = True
    if subprocess.run(['docker', 'container', 'inspect', SERVER], capture_output=True).returncode == 0:
        raise RuntimeError('Owned live-ticket server already exists.')
    original = json_wp('WP_CLI::line(wp_json_encode(["home"=>get_option("home"),"siteurl"=>get_option("siteurl")]));')
    fixture = json_wp(r'''wp_set_current_user(1);
$a=wp_insert_term('Live A '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);
$b=wp_insert_term('Live B '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);
if(is_wp_error($a)||is_wp_error($b))throw new RuntimeException('Directory fixture failed.');
$aid=(int)$a['term_id'];$bid=(int)$b['term_id'];
foreach([$aid,$bid] as $directory){update_term_meta($directory,'submission_form_fields',['fields'=>['label'=>['widget_group'=>'custom','widget_name'=>'text','widget_key'=>'label','field_key'=>'label','type'=>'text','label'=>'Label']],'groups'=>[['label'=>'Main','fields'=>['label']]]]);}
$header=static fn($id,$text)=>['id'=>$id,'elType'=>'widget','widgetType'=>'directorist_listings_header','settings'=>['listings_count_text'=>$text,'show_listings_count'=>'yes'],'elements'=>[]];
$loop=static fn($id,$directory,$view,$children)=>['id'=>$id,'elType'=>'directorist_listings_loop','settings'=>['active_directory_type_id'=>(string)$directory,'active_view_type'=>$view],'elements'=>$children];
$tree=[$loop('live-a-grid',$aid,'grid',[$header('live-a-header','Listings Found')]),$loop('live-b-list',$bid,'list',[$header('live-b-header','B unchanged')]),$loop('live-a-map',$aid,'map',[$header('live-map-header','Map unchanged')])];
$id=wp_insert_post(wp_slash(['post_type'=>'page','post_status'=>'draft','post_author'=>1,'post_title'=>'Owned Elementor live history','meta_input'=>['_elementor_edit_mode'=>'builder','_elementor_data'=>wp_json_encode($tree)]]),true);
if(!is_int($id)||$id<1||true!==\Elementor\Plugin::instance()->documents->get($id,false)->save(['elements'=>$tree]))throw new RuntimeException('Native source fixture failed.');
WP_CLI::line(wp_json_encode(['page'=>$id,'a'=>$aid,'b'=>$bid]));''')
    page = fixture['page']
    terms = [fixture['a'], fixture['b']]
    wp('option', 'update', 'home', ORIGIN)
    wp('option', 'update', 'siteurl', ORIGIN)
    with tempfile.TemporaryDirectory(prefix='dai-el-live-') as temp:
        auth_file = Path(temp) / 'auth.json'
        auth = json_wp(r'''$e=time()+1800;$t=WP_Session_Tokens::get_instance(1)->create($e);WP_CLI::line(wp_json_encode(['token'=>$t,'expires'=>$e,'cookies'=>[['name'=>AUTH_COOKIE,'value'=>wp_generate_auth_cookie(1,$e,'auth',$t)],['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie(1,$e,'logged_in',$t)]]]));''')
        token = auth['token']
        auth_file.write_text(json.dumps({'cookies': [{**cookie, 'domain': '127.0.0.1', 'path': '/', 'expires': auth['expires'], 'httpOnly': True, 'secure': False, 'sameSite': 'Lax'} for cookie in auth['cookies']], 'origins': []}))
        auth_file.chmod(0o600)
        router = ROOT / '.qa/publication/native-builder-model-router.php'
        start = subprocess.run(BASE[:-1] + ['-e', 'PHP_CLI_SERVER_WORKERS=4', '-d', '--name', SERVER, '-p', '127.0.0.1:8099:8080', '--entrypoint', 'php', 'wp82', '-d', 'memory_limit=512M', '-S', '0.0.0.0:8080', '-t', '/repo/.qa/integration/wp71', '/repo/.qa/publication/native-builder-model-router.php'], cwd=ROOT, capture_output=True, text=True, timeout=45)
        if start.returncode:
            raise RuntimeError('Owned native ticket server could not start.')
        server_started = True
        editor_url = f'{ORIGIN}/wp-admin/post.php?post={page}&action=elementor'
        try:
            browser('--state', str(auth_file), 'open', editor_url)
        except RuntimeError as error:
            if 'Operation timed out' not in str(error) or evaluate('location.href') != editor_url:
                raise
        wait_editor()
        capture = '''(() => {const t=elementor.elements.toJSON();return {a:t[0].elements[0].settings.listings_count_text,b:t[1].elements[0].settings.listings_count_text,map:t[2].elements[0].settings.listings_count_text,history:elementor.documents.getCurrent().history.getItems().length};})()'''
        evaluate("$e.run('document/save/draft')")
        browser('reload')
        wait_editor()
        first = evaluate(capture)
        assert first['a'] == 'Listings Found' and first['b'] == 'B unchanged' and first['map'] == 'Map unchanged'
        browser('wait', '--fn', 'window.directoristAIElementorLive && window.directoristAIElementorEditor')
        binding = evaluate(f'window.directoristAIElementorEditor.capture({fixture["a"]})')
        assert binding and binding['directory_id'] == fixture['a'], 'Native saved editor binding unavailable.'
        editor_tree = evaluate("elementor.documents.getCurrent().container.model.get('elements').toJSON({remove:['default','editSettings','defaultEditSettings']})")
        persisted_tree = json_wp(f'WP_CLI::line(get_post_meta({page},"_elementor_data",true));')
        difference = first_diff(persisted_tree, normalized_tree(editor_tree, persisted_tree))
        if difference:
            raise RuntimeError('Saved Elementor source differs from captured editor: ' + difference)
        encoded = base64.b64encode(json.dumps({'page': page, 'directory': fixture['a'], 'binding': binding['binding_id']}).encode()).decode()
        wp('eval', f'update_option("dai_el_live_browser_input",json_decode(base64_decode("{encoded}"),true));')
        stage = json.loads(wp('eval-file', '/repo/.qa/integration/live-ticket-browser-setup.php'))
        assert stage['live_operation'].startswith('builder-live-')
        preflight = evaluate(f'''(async()=>{{const b=window.directoristAIElementorLiveBoot;const r=await fetch(b.endpoint+{json.dumps(stage['live_operation'])},{{credentials:'same-origin',headers:{{'X-WP-Nonce':b.nonce}}}});const x=await r.json();return {{status:r.status,state:x.state||null,error:x.code||null,ticket:!!x.ticket}};}})()''')
        assert preflight['status'] == 200 and preflight['state'] == 'unknown' and preflight['ticket'], f'Owned ticket REST preflight failed: {preflight}'
        evaluate('''(() => {window.__daiNativeErrors=[];const record=(kind,xhr,settings,error)=>window.__daiNativeErrors.push({kind,url:new URL(settings.url,location.href).pathname,action:String(settings.data||'').match(/(?:^|&)action=([^&]+)/)?.[1]||null,status:xhr.status,response:String(xhr.responseText||'').slice(0,1200),error:String(error||'')});jQuery(document).ajaxSend((e,x,s)=>record('send',x,s));jQuery(document).ajaxComplete((e,x,s)=>record('complete',x,s));jQuery(document).ajaxError((e,x,s,error)=>record('error',x,s,error));window.addEventListener('unhandledrejection',event=>window.__daiNativeErrors.push({rejection:String(event.reason),stack:String(event.reason?.stack).slice(0,700)}));return true;})()''')
        try:
            evaluate(f'''(() => {{ window.__daiLiveBrowserResult = {{state:'pending'}}; window.directoristAIElementorLive.apply({json.dumps(stage['live_operation'])}).then(value => {{window.__daiLiveBrowserResult={{state:'done',value}};}}).catch(error => {{window.__daiLiveBrowserResult={{state:'error',message:error.message,stack:String(error.stack).slice(0,900)}};}}); return true; }})()''')
            browser('wait', '--fn', 'window.__daiLiveBrowserResult && window.__daiLiveBrowserResult.state !== "pending"')
            outcome = evaluate('window.__daiLiveBrowserResult')
            if outcome['state'] != 'done':
                raise RuntimeError(f'Native client failed: {outcome}')
            apply = outcome['value']
        except RuntimeError as error:
            diagnostic = json_wp(f'$t=json_decode(get_post_meta({page},"_elementor_data",true),true);$m=get_post_meta({page},"_directorist_ai_elementor_scoped_live",true);WP_CLI::line(wp_json_encode(["text"=>$t[0]["elements"][0]["settings"]["listings_count_text"]??null,"marker"=>is_array($m)?($m["operation_id"]??null):null,"ticket"=>get_option("dai_el_live_ticket_".get_current_blog_id()."_{page}_1",false)!==false]));')
            editor = evaluate('({result:window.__daiLiveBrowserResult||null,history:elementor.documents.getCurrent().history.getItems().length,text:elementor.elements.toJSON()[0].elements[0].settings.listings_count_text,errors:window.__daiNativeErrors||[]})')
            raise RuntimeError(f'{error}; editor: {editor}; native state: {diagnostic}') from error
        assert apply['state'] == 'succeeded' and apply['reviewed_state_current'] is True, 'Native Save was not reconciled.'
        redone = evaluate(capture)
        assert redone['a'] == 'Reviewed browser places found' and redone['b'] == first['b'] and redone['map'] == first['map'], 'Protected scopes changed in live editor.'
        assert redone['history'] > first['history'], 'Native history command was not recorded.'
        native = json_wp(f'$t=json_decode(get_post_meta({page},"_elementor_data",true),true,48,JSON_THROW_ON_ERROR);WP_CLI::line(wp_json_encode(["a"=>$t[0]["elements"][0]["settings"]["listings_count_text"]??null,"b"=>$t[1]["elements"][0]["settings"]["listings_count_text"]??null,"map"=>$t[2]["elements"][0]["settings"]["listings_count_text"]??null]));')
        assert native == {key: redone[key] for key in ('a', 'b', 'map')}, 'Independent native metadata readback changed a protected scope.'
        browser('reload')
        wait_editor()
        reopened = evaluate(capture)
        assert {key: reopened[key] for key in ('a', 'b', 'map')} == native, 'Native reopen differs from saved metadata.'
        print(json.dumps({'suite': 'Elementor approved A/Grid live ticket and native history', 'status': 'passed', 'checks': 9, 'native_command': 'document/elements/settings', 'history': ['undo', 'redo'], 'save': 'document/save/draft', 'readback': 'independent'}))
finally:
    subprocess.run(['agent-browser', 'close'], env=ENV, capture_output=True, text=True)
    if server_started:
        subprocess.run(['docker', 'rm', '-f', SERVER], capture_output=True, text=True)
    if ai_staged:
        shutil.rmtree(AI_PLUGIN)
        AI_BACKUP.rename(AI_PLUGIN)
    if qa_flag_staged:
        QA_FLAG.unlink()
    try:
        if wp('option', 'get', 'dai_el_live_browser_cleanup'):
            wp('eval-file', '/repo/.qa/integration/live-ticket-browser-cleanup.php')
    except Exception:
        pass
    if token:
        try:
            wp('eval', f'WP_Session_Tokens::get_instance(1)->destroy({json.dumps(token)});')
        except Exception:
            pass
    if original:
        wp('option', 'update', 'home', original['home'])
        wp('option', 'update', 'siteurl', original['siteurl'])
    if page:
        wp('post', 'delete', str(page), '--force')
    for term in terms:
        wp('term', 'delete', 'atbdp_listing_types', str(term))
