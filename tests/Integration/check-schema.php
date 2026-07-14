<?php
$wpLoad=dirname(__DIR__,5).'/wp-load.php';require $wpLoad;global $wpdb;
foreach(['olama_pdf_book_projects','olama_pdf_watermark_profiles','olama_pdf_drive_syncs','olama_pdf_drive_files'] as $name){$table=$wpdb->prefix.$name;echo $table,':',($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table?'yes':'no'),PHP_EOL;if(str_ends_with($name,'book_projects'))echo implode(',',array_column($wpdb->get_results("SHOW COLUMNS FROM {$table}",ARRAY_A),'Field')),PHP_EOL;}echo 'schema=',get_option('olama_pdf_tools_schema_version'),PHP_EOL;
