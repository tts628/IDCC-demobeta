<?php
function idccInstallDataState():void
{
    require_once dirname(__DIR__,2).'/env/idcc-mode.php';
    if(idccDemoMode())return;
    ob_start(static function(string $body):string{
        $state=!empty($GLOBALS['IDCC_PG_MISSING_COLUMNS'])?'partial':(!empty($GLOBALS['IDCC_PG_EMPTY_RESULT'])?'empty':'');
        if($state&&!headers_sent())header('X-IDCC-Data-State: '.$state);
        if(!preg_match('/<body\b[^>]*>/i',$body))return $body;
        $message=$state==='partial'?'部分欄位尚未提供，目前以空值顯示。':($state==='empty'?'目前尚無對應資料，請先同步或匯入資料。':'');
        $html='<div id="idcc-data-state" role="status" style="display:'.($message?'block':'none').';padding:10px 14px;margin:8px;background:#fff4cf;color:#493700;border-radius:4px">'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</div>';
        $html.='<script>(function(){function notice(s){var b=document.getElementById("idcc-data-state");if(!b)return;if(s==="empty"||s==="partial"){b.textContent=s==="partial"?"部分欄位尚未提供，目前以空值顯示。":"目前尚無對應資料，請先同步或匯入資料。";b.style.display="block";}}var open=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(){this.addEventListener("load",function(){notice(this.getResponseHeader("X-IDCC-Data-State"));});return open.apply(this,arguments);};})();</script>';
        return preg_replace('/(<body\b[^>]*>)/i','$1'.$html,$body,1);
    });
}
