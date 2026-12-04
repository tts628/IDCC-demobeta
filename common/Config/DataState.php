<?php
function idccInstallDataState():void
{
    require_once dirname(__DIR__,2).'/env/idcc-mode.php';
    if(idccDemoMode())return;
    ob_start(static function(string $body):string{
        $state=!empty($GLOBALS['IDCC_PG_MISSING_COLUMNS'])?'partial':(!empty($GLOBALS['IDCC_PG_EMPTY_RESULT'])?'empty':'');
        if($state&&!headers_sent())header('X-IDCC-Data-State: '.$state);
        if(!preg_match('/<body\b[^>]*>/i',$body))return $body;
        $initial=json_encode($state,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        $script=<<<'JS'
<script>(function(initial){
    if(!window.__idccDataStateConsole){
        var seen={};
        function notice(state){
            if(seen[state])return;
            if(state==='partial'){console.warn('[IDCC] 部分欄位尚未提供，目前以空值顯示。');seen[state]=true;}
            else if(state==='empty'){console.info('[IDCC] 目前尚無對應資料，請先同步或匯入資料。');seen[state]=true;}
        }
        window.__idccDataStateConsole=notice;
        var open=XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open=function(){
            this.addEventListener('load',function(){notice(this.getResponseHeader('X-IDCC-Data-State'));});
            return open.apply(this,arguments);
        };
    }
    window.__idccDataStateConsole(initial);
})(__INITIAL_STATE__);</script>
JS;
        $script=str_replace('__INITIAL_STATE__',$initial,$script);
        return preg_replace_callback('/<body\b[^>]*>/i',static fn($match)=>$match[0].$script,$body,1);
    });
}
