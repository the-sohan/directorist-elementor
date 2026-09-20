<?php
require_once dirname(__DIR__).'/inc/elementor-v4/templates/PricingPlanTableImporter.php';
$importer=new DirectoristElementor\ElementorV4\Templates\PricingPlanTableImporter();
global $wpdb;
$token='package-access-'.wp_generate_uuid4();$term=wp_insert_term($token,'atbdp_listing_types');$directory=(int)$term['term_id'];
$plan_table=$wpdb->prefix.'directorist_plans';$packages=$wpdb->prefix.'directorist_user_packages';$orders=$wpdb->prefix.'directorist_orders';
$before_orders=(int)$wpdb->get_var("SELECT COUNT(*) FROM $orders");$maps=get_option('directorist_template_listing_packages',[]);$old_plan_maps=get_option('directorist_pricing_plans_template_import_map',[]);
$listing=0;$plan_id=0;$package_id=0;$error=null;
$assert=static function($ok,$message){if(!$ok)throw new RuntimeException($message);};
try {
    $r=$importer->import(['schema_version'=>'directorist-pricing-plans-v1','plans'=>[['source_id'=>701,'directory_type_id'=>702,'title'=>$token,'type'=>'package','interval_type'=>'lifetime','is_published'=>1]]],['package_id'=>$token,'conflict_behavior'=>'update','term_id_map'=>['atbdp_listing_types'=>[702=>$directory]]]);
    $assert(!is_wp_error($r),'Plan fixture failed.');$plan_id=$r['plan_id_map'][701];
    $listing=wp_insert_post(['post_type'=>'at_biz_dir','post_status'=>'publish','post_title'=>$token,'post_author'=>1]);
    update_post_meta($listing,'_directory_type',$directory);wp_set_object_terms($listing,[$directory],'atbdp_listing_types',false);
    $assignment=['source_id'=>703,'plan_source_id'=>701,'status'=>'active','started_at'=>'2026-01-01 00:00:00','current_period_end'=>null];
    $package_id=$importer->restore_listing_package($listing,$assignment,[701=>$plan_id],$token);
    $assert(!is_wp_error($package_id),'Package restore failed: '.(is_wp_error($package_id)?$package_id->get_error_message():''));
    $resolved=function_exists('directorist_get_listing_package')?directorist_get_listing_package($listing):directorist_user_package_repository()->get_by_id($package_id);
    $assert($resolved&&(int)$resolved->plan_id===$plan_id&&(int)$resolved->user_id===1,'Imported listing could not resolve its remapped package.');
    $again=$importer->restore_listing_package($listing,$assignment,[701=>$plan_id],$token);
    $assert($again===$package_id,'Repeat import duplicated the package.');
    $assert(0===(int)$wpdb->get_var($wpdb->prepare("SELECT is_recurring FROM $packages WHERE id=%d",$package_id)),'Import activated recurring billing.');
    $assert($before_orders===(int)$wpdb->get_var("SELECT COUNT(*) FROM $orders"),'Import created an order.');
    $assert(is_wp_error($importer->restore_listing_package($listing,$assignment,[],$token)),'Unmapped source plan was accepted as a local plan.');
    $wpdb->update($packages,['last_order_id'=>987654,'is_recurring'=>1],['id'=>$package_id]);
    $assert($package_id===$importer->restore_listing_package($listing,$assignment,[701=>$plan_id],$token),'Purchased destination package identity changed.');
    $assert(987654===(int)$wpdb->get_var($wpdb->prepare("SELECT last_order_id FROM $packages WHERE id=%d",$package_id))&&1===(int)$wpdb->get_var($wpdb->prepare("SELECT is_recurring FROM $packages WHERE id=%d",$package_id)),'Repeat import overwrote destination billing state.');
} catch(Throwable $e){$error=$e->getMessage();}finally{
    if(is_int($package_id)&&$package_id)$wpdb->delete($packages,['id'=>$package_id]);
    if($listing)wp_delete_post($listing,true);
    if($plan_id)$wpdb->delete($plan_table,['id'=>$plan_id]);
    wp_delete_term($directory,'atbdp_listing_types');
    update_option('directorist_template_listing_packages',$maps,false);update_option('directorist_pricing_plans_template_import_map',$old_plan_maps,false);
}
if($error)WP_CLI::error($error);
WP_CLI::success('Listing access assignment remaps plan, owner and directory without orders or recurring billing; repeated import reuses its package.');
