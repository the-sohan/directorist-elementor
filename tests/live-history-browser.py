#!/usr/bin/env python3
"""Disposable Elementor native A/Grid text command, history, Save and reopen probe."""
import json
import os
import subprocess
import tempfile
from pathlib import Path

ROOT = Path('/Users/dev/Documents/www/dirwp7/.worktrees/directorist-ai-phase5-integration')
ORIGIN = 'http://127.0.0.1:8099'
SERVER = 'dai-p5-el-live-history'
SESSION = 'p5-el-live-history'
BASE = ['docker', 'compose', '--env-file', '.qa/integration/docker.env', '-p', 'dai-p5-final', '-f', 'tests/integration/compose.yml', 'run', '--rm']
ENV = {**os.environ, 'AGENT_BROWSER_SESSION': SESSION}
auth_file = None
server_started = False
page = None
terms = []
original = None
token = None


def wp(*args, entry=None):
    command = BASE + (['--entrypoint', entry] if entry else []) + ['wp82', *args]
    result = subprocess.run(command, cwd=ROOT, capture_output=True, text=True, timeout=90)
    if result.returncode:
        raise RuntimeError('Isolated Elementor WP-CLI action failed: ' + result.stderr[-1600:])
    return result.stdout.strip()


def evaluate(script):
    result = subprocess.run(['agent-browser', 'eval', '--json', '--stdin'], input=script, env=ENV, capture_output=True, text=True, timeout=65)
    if result.returncode:
        raise RuntimeError('Native browser evaluation failed: ' + result.stderr[-1500:])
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
            if attempt == 1:
                diagnostic = evaluate('({url:location.href,title:document.title,body:document.body.innerText.slice(0,600),elements:window.elementor?.elements?.length||0})')
                raise RuntimeError(f'Native Elementor editor did not become ready: {diagnostic}')


def json_wp(code):
    return json.loads(wp('eval', code))


try:
    if subprocess.run(['docker', 'container', 'inspect', SERVER], capture_output=True).returncode == 0:
        raise RuntimeError('Owned live-history server already exists.')
    original = json_wp('WP_CLI::line(wp_json_encode(["home"=>get_option("home"),"siteurl"=>get_option("siteurl")]));')
    fixture = json_wp(r'''wp_set_current_user(1);
$a=wp_insert_term('Live A '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);
$b=wp_insert_term('Live B '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);
if(is_wp_error($a)||is_wp_error($b))throw new RuntimeException('Directory fixture failed.');
$aid=(int)$a['term_id'];$bid=(int)$b['term_id'];
$header=static fn($id,$text)=>['id'=>$id,'elType'=>'widget','widgetType'=>'directorist_listings_header','settings'=>['listings_count_text'=>$text,'show_listings_count'=>'yes'],'elements'=>[]];
$loop=static fn($id,$directory,$view,$children)=>['id'=>$id,'elType'=>'directorist_listings_loop','settings'=>['active_directory_type_id'=>(string)$directory,'active_view_type'=>$view],'elements'=>$children];
$card=['id'=>'live-card','elType'=>'directorist_listing_card_template','settings'=>['active_template_key'=>'dir-'.$aid.'-grid','scoped_templates'=>wp_json_encode(['dir-'.$aid.'-grid'=>['directory_type_id'=>$aid,'view_type'=>'grid','elements'=>[]],'dir-'.$aid.'-list'=>['directory_type_id'=>$aid,'view_type'=>'list','elements'=>[]]])],'elements'=>[]];
$tree=[$loop('live-a-grid',$aid,'grid',[$header('live-a-header','Listings Found'),$card]),$loop('live-b-list',$bid,'list',[$header('live-b-header','B unchanged')]),$loop('live-a-map',$aid,'map',[$header('live-map-header','Map unchanged')])];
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
            raise RuntimeError('Owned native history server could not start.')
        server_started = True
        editor_url = f'{ORIGIN}/wp-admin/post.php?post={page}&action=elementor'
        try:
            browser('--state', str(auth_file), 'open', editor_url)
        except RuntimeError as error:
            if 'Operation timed out' not in str(error) or evaluate('location.href') != editor_url:
                raise
        wait_editor()
        capture = '''(() => {const t=elementor.elements.toJSON();return {a:t[0].elements[0].settings.listings_count_text,b:t[1].elements[0].settings.listings_count_text,map:t[2].elements[0].settings.listings_count_text,card:t[0].elements[1].settings.scoped_templates,history:elementor.documents.getCurrent().history.getItems().length};})()'''
        hydrated = f'''(() => {{const t=elementor.elements.toJSON();const s=JSON.parse(t[0].elements[1].settings.scoped_templates);return typeof s['dir-{fixture["a"]}-grid'].label === 'string';}})()'''
        browser('wait', '--fn', hydrated)
        evaluate("$e.run('document/save/draft')")
        browser('reload')
        wait_editor()
        browser('wait', '--fn', hydrated)
        first = evaluate(capture)
        assert first['a'] == 'Listings Found' and first['b'] == 'B unchanged' and first['map'] == 'Map unchanged'
        command = '''(async () => {const c=elementor.getContainer('live-a-header');if(!c)throw new Error('Native header container missing');await $e.run('document/elements/settings',{container:c,settings:{listings_count_text:'Reviewed places found in A'}});return true;})()'''
        assert evaluate(command) is True
        changed = evaluate(capture)
        assert changed['a'] == 'Reviewed places found in A' and changed['b'] == first['b'] and changed['map'] == first['map'] and changed['card'] == first['card'], {'first': first, 'changed': changed}
        browser('wait', '--fn', f'elementor.documents.getCurrent().history.getItems().length > {first["history"]}')
        evaluate("$e.run('document/history/undo')")
        browser('wait', '--fn', "elementor.elements.toJSON()[0].elements[0].settings.listings_count_text === 'Listings Found'")
        undone = evaluate(capture)
        assert undone['a'] == first['a'] and undone['b'] == first['b'] and undone['map'] == first['map'] and undone['card'] == first['card'], f'Native undo did not restore the intended scope: {undone}'
        evaluate("$e.run('document/history/redo')")
        browser('wait', '--fn', "elementor.elements.toJSON()[0].elements[0].settings.listings_count_text === 'Reviewed places found in A'")
        redone = evaluate(capture)
        assert redone['a'] == changed['a'] and redone['b'] == first['b'] and redone['map'] == first['map'] and redone['card'] == first['card'], f'Native redo did not restore the reviewed scope: {redone}'
        evaluate("$e.run('document/save/draft')")
        native = json_wp(f'$t=json_decode(get_post_meta({page},"_elementor_data",true),true,48,JSON_THROW_ON_ERROR);WP_CLI::line(wp_json_encode(["a"=>$t[0]["elements"][0]["settings"]["listings_count_text"]??null,"b"=>$t[1]["elements"][0]["settings"]["listings_count_text"]??null,"map"=>$t[2]["elements"][0]["settings"]["listings_count_text"]??null,"card"=>$t[0]["elements"][1]["settings"]["scoped_templates"]??null]));')
        assert native == {key: redone[key] for key in ('a', 'b', 'map', 'card')}, 'Independent native metadata readback changed a protected scope.'
        browser('reload')
        wait_editor()
        reopened = evaluate(capture)
        assert {key: reopened[key] for key in ('a', 'b', 'map', 'card')} == native, 'Native reopen differs from saved metadata.'
        print(json.dumps({'suite': 'Elementor native A/Grid live history', 'status': 'passed', 'checks': 8, 'page': page, 'native_command': 'document/elements/settings', 'history': ['undo', 'redo'], 'save': 'document/save/draft', 'readback': 'independent'}))
finally:
    subprocess.run(['agent-browser', 'close'], env=ENV, capture_output=True, text=True)
    if server_started:
        subprocess.run(['docker', 'rm', '-f', SERVER], capture_output=True, text=True)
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
