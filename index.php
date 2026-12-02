<?php
declare(strict_types=1);
define('MYRECORDS',true);
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/smtp.php';
require __DIR__.'/app/actions.php';
require __DIR__.'/app/views.php';
require_once __DIR__.'/app/email_usage.php';
require __DIR__.'/app/monday_employees.php';
require __DIR__.'/app/monday_sync.php';
require __DIR__.'/app/monday_reports.php';
require __DIR__.'/app/monday_report_links.php';
require __DIR__.'/app/deletion.php';
if(($_GET['page']??null)==='hr_notifications')hr_notice_endpoint();
if(($_GET['page']??null)==='email_usage')email_usage_endpoint();
if(($_GET['page']??null)==='sync_status')monday_sync_status_endpoint();
ob_start();
try{
 $c=config();db()->query('SELECT id FROM employees LIMIT 1');
 $page=is_string($_GET['page']??null)?$_GET['page']:'home';
 if($_SERVER['REQUEST_METHOD']==='POST'){handle_post();}
 if($page==='oauth_start'){
  $mode=($_GET['mode']??'')==='staff'?'staff':'employee';
  oauth_start($mode,remember_consume_optin($mode,$_GET['remember_optin']??null));
 }
 if($page==='oauth_callback'){oauth_callback();}
 $u=identity();
 switch($page){
 case 'home':if($u)go($u['type']==='staff'?'dashboard':'new');view_home();break;
 case 'new':view_new(require_identity('employee'));break;
 case 'submitted':view_submitted(require_identity('employee'));break;
 case 'history':require_identity('employee');go('new');
 case 'release':http_response_code(410);view_error('Records are now released by email only. Contact HR if you received an older portal link.',$u);break;
 case 'dashboard':view_dashboard(require_identity('staff'));break;
 case 'requests':view_requests(require_identity('staff'));break;
 case 'request':view_request(require_identity('staff'),ident($_GET['id']??null));break;
 case 'employees':view_employees(require_identity('staff',['admin']));break;
 case 'employee_sync':view_monday_employee_sync(require_identity('staff',['admin']));break;
 case 'delete_review':view_deletion_review(require_identity('staff',['admin']));break;
 case 'employee':view_employee(require_identity('staff',['admin']),isset($_GET['id'])?ident($_GET['id']):0);break;
 case 'quarterly':view_quarterly(require_identity('staff',['admin','processor']));break;
 case 'report_sources':view_monday_report_sources(require_identity('staff',['admin']));break;
 case 'report_links':view_monday_report_links(require_identity('staff',['admin']));break;
 case 'settings':view_settings(require_identity('staff',['admin']));break;
 case 'staff':view_staff(require_identity('staff',['admin']));break;
 case 'audit':view_audit(require_identity('staff',['admin']));break;
 default:http_response_code(404);view_error('Page not found.',$u);
 }
}catch(DomainException $e){
 ob_clean();
 if(http_response_code()===200)http_response_code(400);view_error($e->getMessage(),isset($u)?$u:null);
}catch(PDOException $e){
 ob_clean();
 http_response_code(503);
 // Do not expose SQL, credentials or employee data to the browser or application log.
 if($e->getCode()==='23000'){http_response_code(409);view_error('Duplicate email or invalid record reference. No conflicting changes were saved.',isset($u)?$u:null);}
 else{error_log('MyRecords: database operation failed ['.$e->getCode().']');view_error('Database is unavailable or not initialized. Check private configuration and import the database schema.',isset($u)?$u:null);}
}catch(Throwable $e){
 ob_clean();
 http_response_code(503);error_log('MyRecords: application or configuration error ('.get_class($e).')');view_error('Portal setup is incomplete or temporarily unavailable. Contact HR or the system administrator.',isset($u)?$u:null);
}

ob_end_flush();
