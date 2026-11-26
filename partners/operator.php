<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_operators.php';
require_once dirname(__DIR__).'/config/environment.php';
header('Cache-Control: no-store');
if(session_status()!==PHP_SESSION_ACTIVE){session_name('ayoo_operator_application');session_set_cookie_params(['lifetime'=>0,'path'=>'/partners/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);session_start();}
$_SESSION['operator_csrf']??=bin2hex(random_bytes(32));
function opH(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function opV(string $k):string{return opH(is_string($_POST[$k]??null)?$_POST[$k]:'');}
function opOptions(string $key,array $options):void{foreach($options as $v=>$l)echo '<option value="'.opH($v).'"'.(($_POST[$key]??'')===(string)$v?' selected':'').'>'.opH($l).'</option>';}
$success=$_SESSION['operator_success']??false;unset($_SESSION['operator_success']);$error='';$ready=false;
try{$pdo=require dirname(__DIR__).'/config/database.php';$ready=ayooOperatorReady($pdo);}catch(Throwable $e){}
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 try{
    if(!$ready)throw new RuntimeException('Operator applications are not open yet.');
    if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['operator_csrf'],$_POST['csrf']))throw new RuntimeException('Your session expired. Reload and try again.');
    if(!empty($_POST['website']))throw new RuntimeException('Unable to submit this request.');
    if(time()-(int)($_SESSION['operator_last_submit']??0)<60)throw new RuntimeException('Please wait before submitting another application.');
    $v=ayooOperatorApplication($_POST);
    if($v['preferred_at']===null&&!ayooOperatorOptionalMeetingReady($pdo))throw new RuntimeException('Skipping the appointment is not available yet. Please choose a meeting or contact AYOO.');
    $q=$pdo->prepare("SELECT 1 FROM ayoo_operator_applications WHERE email=? AND city=? AND status NOT IN('rejected','withdrawn') LIMIT 1");$q->execute([$v['email'],$v['city']]);if($q->fetchColumn())throw new RuntimeException('An application is already recorded for this email and city. Contact AYOO for updates.');
    $keys=array_keys($v);$pdo->prepare('INSERT INTO ayoo_operator_applications ('.implode(',',$keys).',equipment_agreed_at,consent_at) VALUES ('.implode(',',array_fill(0,count($keys),'?')).',NOW(),NOW())')->execute(array_values($v));
    $_SESSION['operator_last_submit']=time();$_SESSION['operator_success']=$v['preferred_at']===null?'application':'meeting';$_SESSION['operator_csrf']=bin2hex(random_bytes(32));header('Location: operator.php',true,303);exit;
 }catch(Throwable $e){$error=$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to submit your application. Please try again.';}
}
$tz=new DateTimeZone('Asia/Manila');$today=(new DateTimeImmutable('now',$tz))->format('Y-m-d');$last=(new DateTimeImmutable('+180 days',$tz))->format('Y-m-d');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Become an AYOO Operator</title><link rel="stylesheet" href="/assets/landing.css"><link rel="stylesheet" href="/partners/partners.css"><style>body{background:#f9f7fb;color:#26202d;font-family:system-ui,sans-serif}.op{max-width:860px;margin:30px auto;padding:16px}.op header{padding:28px;background:#7026df;color:white;border-radius:18px}.op header h1{font-size:clamp(28px,5vw,42px);margin:12px 0}.op section{background:white;border:1px solid #e6e2ed;border-radius:14px;padding:24px;margin:16px 0}.op h2{font-size:21px;margin:0 0 16px}.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.op label{display:grid;gap:6px;font-weight:600;font-size:14px}.op input:not([type=checkbox]),.op select,.op textarea{width:100%;box-sizing:border-box;border:1px solid #cbc5d3;border-radius:8px;padding:11px;font:inherit;background:#fff;color:#201b27}.wide{grid-column:1/-1}.check{display:flex!important;align-items:flex-start;gap:9px!important;font-weight:400!important}.op button{background:#7026df;color:white;border:0;border-radius:10px;padding:15px;font-weight:700;width:100%;cursor:pointer}.op a{color:#7026df}.op p{line-height:1.6}.notice{border-left:4px solid #7026df;padding:12px;background:#f2ecff}.bad{color:#9b1746}.trap{position:absolute;left:-10000px}@media(max-width:600px){.fields{grid-template-columns:1fr}.op section{padding:17px}}.op{max-width:680px;margin:18px auto;padding:16px 18px 28px}.op> a{font-size:13px;display:inline-block;margin-bottom:16px}.op .wizard-step{margin:12px 0 0;padding:24px;border-radius:18px;box-shadow:0 6px 24px rgba(40,23,68,.045)}.op .welcome-step{padding:0;overflow:hidden}.op .welcome-step header{border-radius:0;padding:32px 26px}.op .welcome-step header span{font-size:12px;font-weight:700;letter-spacing:.13em}.op .welcome-step header h1{font-size:clamp(27px,6vw,36px);line-height:1.15}.op .welcome-step header p{font-size:15px;line-height:1.65;margin-bottom:0}.welcome-note{padding:0 24px;margin:17px 0;font-size:14px;color:#61566d}.op .wizard-step h2{font-size:21px;line-height:1.25;outline:none}.op .fields{gap:14px}.op input:not([type=checkbox]),.op select,.op textarea{font-size:16px;min-height:44px}.op :is(input,select,textarea,button,a):focus-visible{outline:2px solid #7026df;outline-offset:3px}.op input[type=checkbox]{width:19px;height:19px;flex-shrink:0;accent-color:#7026df}.wizard-progress{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13px;color:#62566d;font-weight:600;padding:4px 2px}.wizard-dots{display:flex;gap:7px;align-items:center}.wizard-dots i{width:8px;height:8px;border-radius:99px;background:#dcd4e8;transition:width .18s ease}.wizard-dots i.done{background:#b69be8}.wizard-dots i.active{width:22px;background:#7026df}.wizard-actions{display:flex;gap:10px;padding:16px 0 0}.op .wizard-actions button{font-size:15px;min-height:48px;flex:1;width:auto}.op .wizard-actions .wizard-back{flex:0 0 30%;background:white;color:#7026df;border:1px solid #d7c6f3}.op .wizard-actions button:disabled{opacity:.55;cursor:not-allowed}.op [hidden]{display:none!important}.op .skip-option{display:flex;align-items:center;gap:10px;background:#f8f5ff;border:1px solid #dfd2f6;padding:12px;border-radius:10px;margin:14px 0;cursor:pointer;color:#48218c}.skip-option small{display:block;font-weight:400;color:#64596d;margin-top:3px;font-size:12px}.consent-block{border-top:1px solid #e6e2ed;margin-top:20px;padding-top:16px}.consent-block p{font-size:13px;color:#62566d;margin-bottom:0}.op .notice{margin:12px 0;overflow-wrap:anywhere}@media(max-width:600px){.op{margin:6px auto;padding:12px 14px 24px}.op .wizard-step{padding:18px}.op .welcome-step{padding:0}.op .welcome-step header{padding:28px 20px}.op .wizard-step h2{font-size:20px}.op .fields{gap:12px}.op .wizard-actions{padding-top:12px}}@media(prefers-reduced-motion:reduce){.wizard-dots i{transition:none}}</style></head><body><main class="op"><a href="/partners/">← Be Our Partner</a> · <a href="/operator/">Operator Portal Login</a><?php if($success||!$ready):?><header><span>AYOO FLEET PARTNERSHIP</span><h1>Become an AYOO Operator</h1><p>Recruit and support your own motorcycle and bicycle riders. Discuss a non-exclusive city partnership and proposed commissions with AYOO management. Earnings depend on actual deliveries and the signed agreement; no guaranteed returns.</p></header><?php endif;?>
<?php if($success):?><section><h2>Application submitted</h2><p><?= $success==='application'?'Your application has been received. AYOO will contact you to arrange the next steps.':'Your meeting request is pending confirmation. AYOO will contact you using the details you provided.' ?> No payment is required to apply.</p><a href="/partners/">Return to partners</a></section><?php elseif(!$ready):?><section><p>Operator applications will open soon. Please check back.</p></section><?php else:?>
<?php if($error):?><p class="notice bad" role="alert"><?=opH($error)?></p><?php endif;?>
<form id="operator-wizard" method="post" action="operator.php">
<div class="wizard-progress" hidden aria-label="Application progress"><span id="wizard-count" aria-live="polite"></span><div class="wizard-dots" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div></div><input type="hidden" name="csrf" value="<?=opH($_SESSION['operator_csrf'])?>"><label class="trap">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<section class="wizard-step welcome-step" data-step="0" aria-label="Welcome"><header><span>AYOO FLEET PARTNERSHIP</span><h1>Become an AYOO Operator</h1><p>Recruit and support your own motorcycle and bicycle riders. Discuss a non-exclusive city partnership and proposed commissions with AYOO management. Earnings depend on actual deliveries and the signed agreement; no guaranteed returns.</p></header><p class="welcome-note">Complete four short steps to submit your application.</p></section>
<section class="wizard-step" data-step="1"><h2 tabindex="-1">1. Personal information</h2><div class="fields">
<?php foreach(['first_name'=>'First name','middle_name'=>'Middle name (optional)','last_name'=>'Last name'] as $k=>$label):?><label><?=opH($label)?><input name="<?=$k?>" maxlength="80" <?=$k==='middle_name'?'':'required'?> value="<?=opV($k)?>"></label><?php endforeach;?>
<label>Age<input type="number" name="age" min="18" max="120" required value="<?=opV('age')?>"></label><label>Phone number<input type="tel" name="phone" maxlength="30" placeholder="+63 9XX XXX XXXX" required value="<?=opV('phone')?>"></label><label>Email address<input type="email" name="email" maxlength="190" required value="<?=opV('email')?>"></label><label class="wide">Exact residential address<textarea name="address" maxlength="1000" required rows="3" placeholder="House number, street, barangay, city, province"><?=opV('address')?></textarea></label></div></section>
<section class="wizard-step" data-step="2"><h2 tabindex="-1">2. Business and capital</h2><div class="fields"><label class="wide">Preferred operating city / municipality<input name="city" maxlength="160" required placeholder="City / municipality and province" value="<?=opV('city')?>"></label><label>Potential riders to recruit<select name="recruit_range" required><option value="">Select</option><?php opOptions('recruit_range',['1-10'=>'1–10','11-25'=>'11–25','26-50'=>'26–50','51-100'=>'51–100','100+'=>'More than 100']);?></select></label><label>Estimated available capital<select name="capital_range" required><option value="">Select</option><?php opOptions('capital_range',['below-25000'=>'Below ₱25,000','25000-49999'=>'₱25,000 – ₱49,999','50000-99999'=>'₱50,000 – ₱99,999','100000-249999'=>'₱100,000 – ₱249,999','250000+'=>'₱250,000 and above']);?></select></label><label>Experience managing riders or delivery business<select name="experience" required><option value="">Select</option><?php opOptions('experience',['yes'=>'Yes','no'=>'No']);?></select></label><label class="wide">Why do you want to become an AYOO Operator?<textarea name="motivation" maxlength="2000" required rows="3"><?=opV('motivation')?></textarea></label></div></section>
<section class="wizard-step" data-step="3"><h2 tabindex="-1">3. Mandatory rider equipment</h2><p>For every rider, whether motorcycle or bicycle:</p><p><strong>1 AYOO delivery bag<br>2 AYOO official uniforms</strong></p><p>Equipment prices, procurement terms and responsibilities will be discussed during the meeting.</p><label class="check"><input type="checkbox" name="equipment" value="1" required <?=($_POST['equipment']??'')==='1'?'checked':''?>> I understand and agree to the equipment requirements.</label></section>
<section class="wizard-step" data-step="4"><h2 tabindex="-1">4. Request a partnership meeting</h2><p>Choose a preferred date and time (Philippine time), or skip this for now. AYOO will contact you to confirm the next steps.</p>
<label class="skip-option"><input type="checkbox" name="skip_meeting" value="1" <?=($_POST['skip_meeting']??'')==='1'?'checked':''?>> <span>Skip appointment for now<small>You can arrange a meeting with AYOO later.</small></span></label>
<div class="fields meeting-fields"><label>Preferred date<input type="date" name="meeting_date" min="<?=$today?>" max="<?=$last?>" value="<?=opV('meeting_date')?>"></label><label>Preferred time<select name="meeting_time"><option value="">Select time</option><?php opOptions('meeting_time',['09:00'=>'9:00 AM','10:00'=>'10:00 AM','11:00'=>'11:00 AM','13:00'=>'1:00 PM','14:00'=>'2:00 PM','15:00'=>'3:00 PM','16:00'=>'4:00 PM','17:00'=>'5:00 PM']);?></select></label><label>Meeting method<select name="meeting_method"><option value="">Select</option><?php opOptions('meeting_method',['online'=>'Online meeting','face-to-face'=>'Face-to-face meeting']);?></select></label><label class="wide">Additional questions (optional)<textarea name="questions" maxlength="2000" rows="3"><?=opV('questions')?></textarea></label></div><div class="consent-block"><label class="check"><input type="checkbox" name="consent" value="1" required <?=($_POST['consent']??'')==='1'?'checked':''?>> <span>I consent to AYOO processing my application and contacting me about the partnership, in accordance with the <a href="/privacy/" target="_blank" rel="noopener">Privacy Policy</a>.</span></label><p>No payment is required to submit. This is an application, not an investment contract or confirmed appointment.</p></div></section>
<div class="wizard-actions"><button type="button" class="wizard-back" hidden>Back</button><button type="button" class="wizard-next" hidden>Next</button><button type="submit" class="wizard-submit">Submit Application</button></div>
</form><script>
(function(){
 var form=document.getElementById('operator-wizard');if(!form)return;
 var steps=Array.from(form.querySelectorAll('.wizard-step')),dots=Array.from(form.querySelectorAll('.wizard-dots i'));
 var progress=form.querySelector('.wizard-progress'),counter=document.getElementById('wizard-count');
 var back=form.querySelector('.wizard-back'),next=form.querySelector('.wizard-next'),submit=form.querySelector('.wizard-submit');
 var skip=form.elements.skip_meeting,meeting=form.querySelector('.meeting-fields');
 var appointment=['meeting_date','meeting_time','meeting_method'].map(function(k){return form.elements[k];});
 var current=0,submitting=false;
 function updateMeeting(){
  var skipped=skip.checked;
  appointment.forEach(function(el){el.disabled=skipped;el.required=!skipped;});
  meeting.hidden=skipped;
  // Keep optional questions available even when an appointment is skipped.
  var questions=form.elements.questions;
  if(skipped){meeting.hidden=false;Array.from(meeting.children).forEach(function(label){label.hidden=!label.contains(questions);});}
  else{Array.from(meeting.children).forEach(function(label){label.hidden=false;});}
  submit.textContent=skipped?'Submit Application':'Submit Application & Request Meeting';
 }
 function show(index,moveFocus){
  current=index;
  steps.forEach(function(step,i){step.hidden=i!==index;});
  dots.forEach(function(dot,i){dot.classList.toggle('active',i===index);dot.classList.toggle('done',i<index);});
  counter.textContent=index===0?'Getting started':'Step '+index+' of 4';
  back.hidden=index===0;next.hidden=index===4;submit.hidden=index!==4;
  if(moveFocus){var heading=steps[index].querySelector('h2')||steps[index].querySelector('h1');if(heading){heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true});}window.scrollTo(0,0);}
 }
 function firstInvalid(step){return Array.from(step.querySelectorAll('input,select,textarea')).find(function(el){return el.willValidate&&!el.validity.valid;});}
 function validate(index){var invalid=firstInvalid(steps[index]);if(invalid){invalid.reportValidity();return false;}return true;}
 skip.addEventListener('change',updateMeeting);
 back.addEventListener('click',function(){if(current>0)show(current-1,true);});
 next.addEventListener('click',function(){if(current<4&&validate(current))show(current+1,true);});
 form.addEventListener('submit',function(e){
  if(current<4){e.preventDefault();if(validate(current))show(current+1,true);return;}
  for(var i=1;i<steps.length;i++){var invalid=firstInvalid(steps[i]);if(invalid){e.preventDefault();show(i,true);invalid.reportValidity();return;}}
  if(submitting){e.preventDefault();return;}submitting=true;submit.disabled=true;submit.textContent='Submitting…';
 });
 form.noValidate=true;progress.hidden=false;updateMeeting();
 var error=document.querySelector('.notice.bad'),initial=0;
 if(error){var message=error.textContent.toLowerCase();initial=4;
  if(/first name|last name|middle name|address|email|mobile|applicants must|phone|age/.test(message))initial=1;
  else if(/city|recruit range|capital range|experience|motivation/.test(message))initial=2;
  else if(/equipment/.test(message)&&!form.elements.equipment.checked)initial=3;
  for(var i=1;i<steps.length;i++){if(firstInvalid(steps[i])){initial=i;break;}}
 }
 show(initial,false);
})();
</script><?php endif;?></main></body></html>
