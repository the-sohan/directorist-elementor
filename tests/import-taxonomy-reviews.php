<?php
$service=DirectoristElementor\ElementorV4\Templates\TemplateImportService::get_instance();
$invoke=static function($name,...$args)use($service){$m=new ReflectionMethod($service,$name);$m->setAccessible(true);return $m->invokeArgs($service,$args);};
$assert=static function($ok,$msg){if(!$ok)throw new RuntimeException($msg);};
$property=new ReflectionProperty($service,'active_term_slug_map');$property->setAccessible(true);$property->setValue($service,['atbdp_listing_types'=>['travel'=>'travel-2'],'at_biz_dir-location'=>['bali'=>'bali-2']]);
$element=['widgetType'=>'directorist_all_locations','settings'=>['directory_type'=>['travel'],'default_directory_type'=>'travel','slug'=>'bali','locations_per_page'=>6]];
$mapped=$invoke('remap_imported_elementor_value',$element,[],'','',null,true,true);
$assert($mapped['settings']['directory_type']===['travel-2']&&$mapped['settings']['default_directory_type']==='travel-2'&&$mapped['settings']['slug']==='bali-2','Slug-valued controls did not follow mapped terms.');
$assert($mapped['settings']['locations_per_page']===6,'Unrelated query control changed.');
$assert($mapped===$invoke('remap_imported_elementor_value',$mapped,[],'','',null,false,true),'Destination content was remapped a second time.');
$order_map=['at_biz_dir-location'=>[103=>11,101=>13,102=>12]];
$ordered=$invoke('remap_imported_elementor_value',$element,$order_map,'','',null,true,true);
$assert('13,12,11'===$ordered['settings']['imported_term_order'],'Original ID ordering was not preserved.');
$old_user=get_current_user_id();wp_set_current_user(1);
try {
    $author=['widgetType'=>'directorist_single_listing_author_profile','settings'=>['preview_author_id'=>'99999','author_id'=>0]];
    $author=$invoke('remap_imported_elementor_value',$author,[],'','',null,true,true);
    $assert('1'===$author['settings']['preview_author_id']&&0===$author['settings']['author_id'],'Explicit/dynamic author contexts were not preserved.');
} finally {wp_set_current_user($old_user);}
$package='review-regression-'.wp_generate_uuid4();$listing=wp_insert_post(['post_type'=>'at_biz_dir','post_status'=>'publish','post_title'=>$package]);
$local=wp_insert_comment(['comment_post_ID'=>$listing,'comment_content'=>'Local review','comment_approved'=>'1','comment_type'=>'review']);
$obsolete=wp_insert_comment(['comment_post_ID'=>$listing,'comment_content'=>'Old imported review','comment_approved'=>'1','comment_type'=>'review']);
update_comment_meta($obsolete,'_directorist_import_package_id',$package);
$session=new DirectoristElementor\ElementorV4\Templates\ImportSession($package,'1.0.0');$error=null;
try {
    $comment=['source_id'=>99,'content'=>'Current source review','date'=>'2026-05-21 06:01:42','date_gmt'=>'2026-05-21 06:01:42','approved'=>'1','type'=>'review','meta'=>['rating'=>['5']]];
    $assert(1===$invoke('restore_listing_component_comments',$session,$listing,701,[$comment],''),'Source review was not restored.');
    $assert(!get_comment($obsolete)&&get_comment($local),'Obsolete owned review remained or local review was removed.');
    $invoke('restore_listing_component_comments',$session,$listing,701,[$comment],'');
    $assert(2===(int)get_comments(['post_id'=>$listing,'count'=>true,'status'=>'all']),'Repeat import duplicated reviews.');
    $invoke('restore_listing_component_comments',$session,$listing,701,[],'');
    $assert(1===(int)get_comments(['post_id'=>$listing,'count'=>true,'status'=>'all'])&&get_comment($local),'Empty source set was not reconciled safely.');
} catch(Throwable $e){$error=$e->getMessage();} finally {wp_delete_post($listing,true);}
if($error)WP_CLI::error($error);
WP_CLI::success('Slug control mapping and owned review reconciliation passed.');
