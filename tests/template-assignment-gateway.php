<?php
/** Native Elementor template proposal/approval/stage/result, in an isolated QA site. */
if(!defined('WP_CLI')||!WP_CLI||!str_ends_with(home_url(),'.invalid')){exit(2);}
use DirectoristAIPro\Storage\Database;
use DirectoristAIPro\Storage\Schema;
use DirectoristAIPro\Capabilities\Actor;
use DirectoristAIPro\Capabilities\Context;
use DirectoristAIPro\Capabilities\Registry;
use DirectoristAIPro\Capabilities\Gateway;
use DirectoristAIPro\Validation\SchemaRegistry;
use DirectoristAIPro\Validation\ContractValidator;
use DirectoristAIPro\Approvals\ApprovalService;
use DirectoristAIPro\Approvals\ApprovedEffectExecutor;
use DirectoristAIPro\Approvals\EffectHandlerRegistry;
use DirectoristAIPro\Builder\BuilderModule;
use DirectoristAIPro\Builder\BuilderDraftResultApi;
use DirectoristAIPro\Builder\BuilderTemplateAssignmentResult;
use DirectoristAIPro\Storage\ConversationStore;
use DirectoristAIPro\Runtime\RunStore;
use DirectoristAIPro\Effects\EffectLedger;
$checks=0;$posts=[];$terms=[];$previous=get_current_user_id();
$assert=static function(bool $ok,string $label)use(&$checks):void{if(!$ok){throw new RuntimeException('FAILED: '.$label);}++$checks;};
global $wpdb;$site=clone$wpdb;$site->set_prefix('dai_el_template_'.bin2hex(random_bytes(4)).'_');$db=new Database($site);
try{
 Schema::migrate($db);wp_set_current_user(1);$actor=Actor::user(1);
 $requested='single';
 $families=['taxonomy_category'=>['directorist-listing-category-archive','include/directorist_listing_category_archives'],'taxonomy_location'=>['directorist-listing-location-archive','include/directorist_listing_location_archives'],'taxonomy_tag'=>['directorist-listing-tag-archive','include/directorist_listing_tag_archives'],'author_listing'=>['directorist-listing-author-archive','include/directorist_listing_author_archive'],'home_search'=>['directorist-home-search-result','include/directorist_home_search_result']];
 if('single'!==$requested&&!isset($families[$requested])){throw new RuntimeException('Unsupported owned template fixture family.');}
 $single='single'===$requested;$directory=null;
 if($single){
  $created=wp_insert_term('Owned AI template directory '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);$assert(!is_wp_error($created),'owned directory inserted');$directory=(int)$created['term_id'];$terms[]=$directory;
  update_term_meta($directory,'submission_form_fields',['fields'=>['label'=>['widget_group'=>'custom','widget_name'=>'text','widget_key'=>'label','field_key'=>'label','type'=>'text','label'=>'Label']],'groups'=>[['label'=>'Main','fields'=>['label']]]]);
  \DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
 }
 $kind=$single?'template:single_listing':'template:'.$requested;
 $type=$single?'directorist-single-listing-directory-'.$directory:$families[$requested][0];
 $condition=$single?'include/directorist_listing/directorist_listing_directory/'.$directory:$families[$requested][1];
 $other_created=wp_insert_term('Owned second assignment directory '.bin2hex(random_bytes(4)),ATBDP_DIRECTORY_TYPE);$assert(!is_wp_error($other_created),'second owned directory exists');$other_directory=(int)$other_created['term_id'];$terms[]=$other_directory;
 \DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
 $other_type='directorist-single-listing-directory-'.$other_directory;
 $other_template=wp_insert_post(wp_slash(['post_type'=>'elementor_library','post_status'=>'publish','post_author'=>1,'post_title'=>'Owned active other-directory template','meta_input'=>['_elementor_template_type'=>$other_type,'_elementor_edit_mode'=>'builder','_elementor_data'=>'[]']]),true);$assert(is_int($other_template)&&$other_template>0,'other-directory active native template exists');$posts[]=$other_template;
 $other_manager=\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();$other_saved=$other_manager->save_conditions($other_template,[['include','directorist_listing','directorist_listing_directory',(string)$other_directory]]);
 $assert($other_saved&&['include/directorist_listing/directorist_listing_directory/'.$other_directory]===get_post_meta($other_template,'_elementor_conditions',true),'other-directory condition saved through native Pro manager');
 $listing_type=\DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->get_listing_post_type();
 $taxonomy=\DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->get_directory_taxonomy();
 $listing=wp_insert_post(['post_type'=>$listing_type,'post_status'=>'publish','post_author'=>1,'post_title'=>'Owned assignment consumer'],true);$assert(is_int($listing)&&$listing>0,'owned listing consumer exists');$posts[]=$listing;
 $assert(true===directorist_set_listing_directory($listing,$directory),'listing belongs to owned directory through native setter');
 $other_listing=wp_insert_post(['post_type'=>$listing_type,'post_status'=>'publish','post_author'=>1,'post_title'=>'Owned other-directory consumer'],true);$assert(is_int($other_listing)&&$other_listing>0,'other-directory listing consumer exists');$posts[]=$other_listing;
 $assert(true===directorist_set_listing_directory($other_listing,$other_directory),'other listing uses sole native directory marker');
 $id=wp_insert_post(wp_slash(['post_type'=>'elementor_library','post_status'=>'draft','post_author'=>1,'post_title'=>'Owned native AI template source','post_content'=>'Protected original template','meta_input'=>['_elementor_template_type'=>$type,'_elementor_conditions'=>[$condition],'_elementor_edit_mode'=>'builder','_elementor_data'=>'[]']]),true);
 $assert(is_int($id)&&$id>0,'source native template exists');$posts[]=$id;
 $native=\Elementor\Plugin::instance()->documents->get($id);$native->get_elements_raw_data();
 $before=wp_json_encode([get_post($id),get_post_meta($id)]);
 $document=(object)['builder'=>'elementor','native_kind'=>$kind,'native_id'=>'post:'.$id];
 $scope=(object)['directory_id'=>null===$directory?null:(string)$directory,'view'=>$single?'single':null,'breakpoint_id'=>null,'interaction'=>'normal'];
 $conversation=(new ConversationStore($db))->create($actor->owner(),'el-template-conversation','builder',(object)['target'=>'post:'.$id,'builder_document'=>$document,'builder_scope'=>$scope],3600);
 $run=(new RunStore($db))->accept(new Context($actor,'builder','ui'),$conversation['public_id'],'el-template-turn',wp_json_encode(['text'=>'Prepare a separate unassigned editable native template draft.','artifact_refs'=>[],'reply_to_run_id'=>null,'expected_run_version'=>null]))['run'];
 $db->query('UPDATE '.$db->table('runs')." SET state='running' WHERE id=%d",[(int)$run['id']]);
 $context=new Context($actor,'builder','worker',$conversation['public_id'],$run['public_id']);
 $schemas=new SchemaRegistry();$registry=new Registry($schemas);$module=new BuilderModule(null,$db);$module->register($registry,$schemas);$handlers=new EffectHandlerRegistry();$module->register_effects($handlers);
 $gateway=new Gateway($registry,new ContractValidator($schemas),new ApprovedEffectExecutor(new ApprovalService($db),$handlers,new EffectLedger($db)));
 $inspect=$gateway->execute('builder.inspect',wp_json_encode(['document'=>$document,'directory_id'=>$directory,'editor_binding_id'=>null,'scope'=>$scope,'selection'=>[],'include_authoring'=>true,'authoring_components'=>[(object)['provider_id'=>'elementor/core','native_id'=>'heading']]]),$context);
 if(true!==($inspect->authoring->can_propose_private_draft??false)){WP_CLI::line(wp_json_encode(['authoring'=>$inspect->authoring??null,'graph_completeness'=>$inspect->graph->completeness??null,'coverage'=>$inspect->graph->consumer_coverage??null,'omissions'=>$inspect->graph->omissions??null,'semantic'=>$inspect->semantic_report??null]));}
 $assert(true===($inspect->authoring->can_propose_private_draft??false),'current source graph and installed contract permit private template authoring');
 $assert('partial'===$inspect->graph->consumer_coverage&&false===$inspect->semantic_report->accepted&&in_array('consumer_coverage_incomplete',array_map(static fn(object$d):string=>$d->code,$inspect->semantic_report->diagnostics),true),'ordinary shared graph remains incomplete despite private copy readiness');
 try{(new \DirectoristAIPro\Builder\GraphSnapshotStore($db))->current($actor->owner(),$inspect->document_key,new \DirectoristAIPro\Builder\GraphVersion((array)$inspect->graph->version),2000,5000,true);throw new RuntimeException('Partial template granted full consumer authority.');}catch(\DirectoristAIPro\Validation\ContractException$error){$assert(in_array($error->error_code(),['incomplete_graph','needs_expansion'],true),'default full-consumer snapshot remains denied');}
 $roots=array_values(array_filter($inspect->graph->nodes,static fn(object$n):bool=>($n->locator->slot_path??[])===['document']));$assert(count($roots)===1,'actual source has one exact native document root');
 $changes=[(object)['op'=>'insert','parent'=>$roots[0]->locator,'position'=>0,'scope'=>$scope,'subtree'=>(object)['root_client_id'=>'new-heading','nodes'=>[(object)['client_id'=>'new-heading','provider_id'=>'elementor/core','native_id'=>'heading','attributes'=>(object)['title'=>'Reviewed native template heading']]],'edges'=>[]]]];
 $proposal=$gateway->execute('builder.draft_propose',wp_json_encode(['request_id'=>'el-template-draft','document'=>$document,'directory_id'=>$directory,'scope'=>$scope,'intent'=>'private_template_draft','changes'=>$changes]),$context);
 $assert('pending'===$proposal->review->state&&$before===wp_json_encode([get_post($id),get_post_meta($id)]),'native proposal leaves source and assignment unchanged');
 $commit=wp_json_encode(['approval_id'=>$proposal->review->id,'operation_id'=>$proposal->operation_id,'review_hash'=>$proposal->review->review_hash]);
 try{$gateway->execute('builder.stage',$commit,$context);throw new RuntimeException('Template stage bypassed approval.');}catch(\DirectoristAIPro\Validation\ContractException$error){$assert('approval_required'===$error->error_code(),'template stage requires exact human approval');}
 (new ApprovalService($db))->decide($actor,$proposal->review->id,$proposal->review->review_hash,'approve');
 $receipt=$gateway->execute('builder.stage',$commit,$context);$outcomes=get_object_vars($receipt->targets);$outcome=reset($outcomes);$draft=$outcome->effects->draft_post_id??0;if($draft>0){$posts[]=$draft;}
 $assert('succeeded'===$receipt->state&&$draft>0,'production Gateway stages the reviewed native template');
 $request=new WP_REST_Request('GET','/directorist-ai/v1/builder/drafts/'.$proposal->operation_id);$request->set_param('operation_id',$proposal->operation_id);$api=new BuilderDraftResultApi($db);$result=$api->read($request);
 $assert(is_array($result)&&$draft===$result['draft_post_id']&&true===$result['reviewed_content_current']&&false===$result['can_publish_page']&&str_contains($result['edit_url'],'action=elementor'),'owned result opens actual template editor without page publication authority');
 $assert('elementor_library'===get_post_type($draft)&&'draft'===get_post_status($draft)&&$id===(int)get_post_field('post_parent',$draft)&&$type===get_post_meta($draft,'_elementor_template_type',true)&&in_array(get_post_meta($draft,'_elementor_conditions',true),['',[]],true),'template is private with exact native type and no assignment');
 $assert($before===wp_json_encode([get_post($id),get_post_meta($id)]),'source native state and active conditions remain byte preserved');
 $tree=json_decode(get_post_meta($draft,'_elementor_data',true),true);$assert('Reviewed native template heading'===($tree[0]['settings']['title']??null),'independent native readback matches reviewed text');
 $retry=$gateway->execute('builder.stage',$commit,$context);$assert(wp_json_encode($retry)===wp_json_encode($receipt),'terminal approval retry returns original template receipt');
 $wrong=false;try{$gateway->execute('builder.template_assign_propose',wp_json_encode(['request_id'=>'wrong-directory','draft_operation_id'=>$proposal->operation_id,'directory_id'=>$directory+1]),$context);}catch(\DirectoristAIPro\Validation\ContractException$error){$wrong=true;}$assert($wrong,'wrong directory cannot name owned stage');
 $assign1=$gateway->execute('builder.template_assign_propose',wp_json_encode(['request_id'=>'assign-consumer-stale','draft_operation_id'=>$proposal->operation_id,'directory_id'=>$directory]),$context);
 $assign_commit1=wp_json_encode(['approval_id'=>$assign1->review->id,'operation_id'=>$assign1->operation_id,'review_hash'=>$assign1->review->review_hash]);
 try{$gateway->execute('builder.template_assign',$assign_commit1,$context);throw new RuntimeException('Assignment bypassed approval.');}catch(\DirectoristAIPro\Validation\ContractException$error){$assert('approval_required'===$error->error_code(),'assignment requires its own human approval');}
 (new ApprovalService($db))->decide($actor,$assign1->review->id,$assign1->review->review_hash,'approve');
 $late=wp_insert_post(['post_type'=>$listing_type,'post_status'=>'publish','post_author'=>1,'post_title'=>'Late assignment consumer'],true);$assert(is_int($late)&&$late>0,'late consumer exists');$posts[]=$late;directorist_set_listing_directory($late,$directory);
 $stale=$gateway->execute('builder.template_assign',$assign_commit1,$context);$assert('failed'===$stale->state&&'draft'===get_post_status($draft)&&in_array(get_post_meta($draft,'_elementor_conditions',true),['',[]],true),'consumer drift after review blocks native assignment');
 wp_delete_post($late,true);$posts=array_values(array_diff($posts,[$late]));
 $assign=$gateway->execute('builder.template_assign_propose',wp_json_encode(['request_id'=>'assign-current','draft_operation_id'=>$proposal->operation_id,'directory_id'=>$directory]),$context);
 $assign_commit=wp_json_encode(['approval_id'=>$assign->review->id,'operation_id'=>$assign->operation_id,'review_hash'=>$assign->review->review_hash]);
 (new ApprovalService($db))->decide($actor,$assign->review->id,$assign->review->review_hash,'approve');
 $assigned=$gateway->execute('builder.template_assign',$assign_commit,$context);$assert('succeeded'===$assigned->state&&'publish'===get_post_status($draft)&&[$condition]===get_post_meta($draft,'_elementor_conditions',true),'approved native assignment publishes exact Pro condition');
 $again=$gateway->execute('builder.template_assign',$assign_commit,$context);$assert(wp_json_encode($again)===wp_json_encode($assigned),'settled assignment retry does not repeat native write');
 $assignment_request=new WP_REST_Request('GET','/directorist-ai/v1/builder/assignments/'.$assign->operation_id);$assignment_request->set_param('operation_id',$assign->operation_id);$assignment_api=new BuilderTemplateAssignmentResult($db);$assigned_result=$assignment_api->read($assignment_request);
 $assert(is_array($assigned_result)&&true===$assigned_result['assigned_at_operation']&&true===$assigned_result['reviewed_state_current'],'owned assignment result binds settled ledger and current native state');
 // The installed filter reads the site's real tables; this fixture has an isolated operation schema.
 $fixture_receipt_filter=static fn(bool$valid,int$draft_id,string$operation_id,$marker):bool=>$assignment_api->elementor_receipt_valid($valid,$draft_id,$operation_id,$marker);
 add_filter('directorist_ai_elementor_assignment_receipt_valid',$fixture_receipt_filter,20,4);
 $marker=get_post_meta($draft,\DirectoristElementor\AI\ElementorTemplateAssignmentAdapter::MARKER,true);
 $assert(true===$assignment_api->elementor_receipt_valid(false,$draft,$assign->operation_id,$marker),'native guard verifies exact settled assignment receipt');
 global $wp_query;$old_query=$wp_query;$wp_query=new WP_Query(['post_type'=>$listing_type,'p'=>$listing]);$manager=\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();$manager->clear_location_cache();$documents=$manager->get_documents_for_location('single');$wp_query=$old_query;
 $assert(isset($documents[$draft]),'actual Pro frontend resolver selects reviewed template for owned listing');
 $wp_query=new WP_Query(['post_type'=>$listing_type,'p'=>$other_listing]);$manager->clear_location_cache();$other_documents=$manager->get_documents_for_location('single');$wp_query=$old_query;
 $assert(isset($other_documents[$other_template])&&!isset($other_documents[$draft]),'native Pro resolver keeps other directory on its existing template');
 $restore1=$gateway->execute('builder.template_restore_propose',wp_json_encode(['request_id'=>'restore-stale','assignment_operation_id'=>$assign->operation_id]),$context);
 $restore_commit1=wp_json_encode(['approval_id'=>$restore1->review->id,'operation_id'=>$restore1->operation_id,'review_hash'=>$restore1->review->review_hash]);
 try{$gateway->execute('builder.template_restore',$restore_commit1,$context);throw new RuntimeException('Restore bypassed approval.');}catch(\DirectoristAIPro\Validation\ContractException$error){$assert('approval_required'===$error->error_code(),'inverse requires separate human approval');}
 (new ApprovalService($db))->decide($actor,$restore1->review->id,$restore1->review->review_hash,'approve');
 $saved_data=get_post_meta($draft,'_elementor_data',true);update_post_meta($draft,'_elementor_data',$saved_data.' ');
 $stale_restore=$gateway->execute('builder.template_restore',$restore_commit1,$context);$assert('failed'===$stale_restore->state&&'publish'===get_post_status($draft),'newer native content blocks reviewed inverse');
 update_post_meta($draft,'_elementor_data',wp_slash($saved_data));
 $restore=$gateway->execute('builder.template_restore_propose',wp_json_encode(['request_id'=>'restore-current','assignment_operation_id'=>$assign->operation_id]),$context);
 $restore_commit=wp_json_encode(['approval_id'=>$restore->review->id,'operation_id'=>$restore->operation_id,'review_hash'=>$restore->review->review_hash]);(new ApprovalService($db))->decide($actor,$restore->review->id,$restore->review->review_hash,'approve');
 $restored=$gateway->execute('builder.template_restore',$restore_commit,$context);$assert('succeeded'===$restored->state&&'draft'===get_post_status($draft)&&in_array(get_post_meta($draft,'_elementor_conditions',true),['',[]],true),'separately approved inverse deactivates exact owned template');
 $restore_request=new WP_REST_Request('GET','/directorist-ai/v1/builder/assignments/'.$restore->operation_id);$restore_request->set_param('operation_id',$restore->operation_id);$restored_result=$assignment_api->read($restore_request);
 $assert(is_array($restored_result)&&true===$restored_result['restored_at_operation']&&true===$restored_result['reviewed_state_current'],'inverse result verifies current native state');
 $assert($before===wp_json_encode([get_post($id),get_post_meta($id)]),'original source remains byte preserved through assignment and inverse');
 $next_proposal=$gateway->execute('builder.draft_propose',wp_json_encode(['request_id'=>'el-template-post-assignment-save','document'=>$document,'directory_id'=>$directory,'scope'=>$scope,'intent'=>'private_template_draft','changes'=>$changes]),$context);
 (new ApprovalService($db))->decide($actor,$next_proposal->review->id,$next_proposal->review->review_hash,'approve');
 $next_commit=wp_json_encode(['approval_id'=>$next_proposal->review->id,'operation_id'=>$next_proposal->operation_id,'review_hash'=>$next_proposal->review->review_hash]);
 $next_stage=$gateway->execute('builder.stage',$next_commit,$context);$parts=get_object_vars($next_stage->targets);$next_part=reset($parts);$next_draft=$next_part->effects->draft_post_id??0;if($next_draft>0){$posts[]=$next_draft;}
 $assert('succeeded'===$next_stage->state&&$next_draft>0,'second owned template stage exists for later native editor save');
 $next_assign=$gateway->execute('builder.template_assign_propose',wp_json_encode(['request_id'=>'assign-post-save','draft_operation_id'=>$next_proposal->operation_id,'directory_id'=>$directory]),$context);
 (new ApprovalService($db))->decide($actor,$next_assign->review->id,$next_assign->review->review_hash,'approve');
 $next_assigned=$gateway->execute('builder.template_assign',wp_json_encode(['approval_id'=>$next_assign->review->id,'operation_id'=>$next_assign->operation_id,'review_hash'=>$next_assign->review->review_hash]),$context);
 $assert('succeeded'===$next_assigned->state,'second template assignment settles in ledger');
 $next_request=new WP_REST_Request('GET','/directorist-ai/v1/builder/assignments/'.$next_assign->operation_id);$next_request->set_param('operation_id',$next_assign->operation_id);$next_marker=get_post_meta($next_draft,\DirectoristElementor\AI\ElementorTemplateAssignmentAdapter::MARKER,true);
 $assert(true===apply_filters('directorist_ai_elementor_assignment_receipt_valid',false,$next_draft,$next_assign->operation_id,$next_marker),'isolated settled ledger proves second assignment before editor save');
 $next_doc=\Elementor\Plugin::instance()->documents->get($next_draft,false);$next_tree=json_decode(get_post_meta($next_draft,'_elementor_data',true),true,48,JSON_THROW_ON_ERROR);$next_tree[0]['settings']['title']='Manually revised assigned heading';
 $native_saved=$next_doc instanceof \Elementor\Core\Base\Document&&true===$next_doc->save(['elements'=>$next_tree]);$saved_conditions=get_post_meta($next_draft,'_elementor_conditions',true);
 $assert($native_saved&&[$condition]===$saved_conditions&&str_contains((string)get_post_meta($next_draft,'_elementor_data',true),'Manually revised assigned heading'),'changed native heading save preserves only settled exact assignment condition');
 $next_result=$assignment_api->read($next_request);
 $assert(is_array($next_result)&&true===$next_result['assigned_at_operation']&&false===$next_result['reviewed_state_current'],'later native save retains historical receipt but clears current reviewed state');
 try{$gateway->execute('builder.template_restore_propose',wp_json_encode(['request_id'=>'restore-edited-template','assignment_operation_id'=>$next_assign->operation_id]),$context);throw new RuntimeException('New native edit allowed inverse.');}catch(\DirectoristAIPro\Validation\ContractException$error){$assert(in_array($error->error_code(),['evidence_stale','stale_version'],true),'manual edit blocks inverse review of old assignment snapshot: '.$error->error_code());}
 WP_CLI::line(wp_json_encode(['suite'=>'Native Elementor template assignment Gateway','kind'=>$kind,'checks'=>$checks,'wp'=>$GLOBALS['wp_version'],'php'=>PHP_VERSION,'lane'=>defined('IS_PRO_ELEMENTS')?'pro-elements':'elementor-pro','status'=>'passed','provider_requests'=>0,'native_browser'=>'unverified']));
}finally{
 if(isset($fixture_receipt_filter)){remove_filter('directorist_ai_elementor_assignment_receipt_valid',$fixture_receipt_filter,20);}
 foreach(array_reverse($posts)as$id){wp_delete_post($id,true);}foreach($terms as$id){wp_delete_term($id,ATBDP_DIRECTORY_TYPE);}
 foreach(array_reverse(array_merge(['meta'],array_keys(Schema::definitions())))as$table){$db->query('DROP TABLE IF EXISTS '.$db->table($table));}wp_set_current_user($previous);
}
