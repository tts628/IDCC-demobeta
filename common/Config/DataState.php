<?php
function idccInstallDataState():void
{
    require_once dirname(__DIR__,2).'/env/idcc-mode.php';
    if(idccDemoMode())return;
    ob_start(static function(string $body):string{
        $columns=array_values(array_unique(array_filter($GLOBALS['IDCC_PG_MISSING_COLUMNS']??[],'is_string')));
        sort($columns,SORT_STRING);
        $state=$columns?'partial':(!empty($GLOBALS['IDCC_PG_EMPTY_RESULT'])?'empty':'');
        $details=['columns'=>$columns,'total'=>count($columns)];
        // Keep response headers bounded and ASCII-only, including non-ASCII identifiers.
        $headerDetails=$details;
        while(true) {
            $encoded=base64_encode(json_encode($headerDetails,JSON_INVALID_UTF8_SUBSTITUTE));
            if(strlen($encoded)<=6000)break;
            array_pop($headerDetails['columns']);
        }
        if($columns&&!headers_sent())header('X-IDCC-Missing-Columns: '.$encoded);
        if($state&&!headers_sent())header('X-IDCC-Data-State: '.$state);
        if(!preg_match('/<body\b[^>]*>/i',$body))return $body;
        $initial=json_encode(['state'=>$state,'details'=>$details],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);
        $script=<<<'JS'
<script>(function(initial){
    if(!window.__idccDataStateConsole){
        var seen={};
        function notice(state,details){
            details=details||{};
            var columns=Array.isArray(details.columns)?details.columns.slice().sort():[];
            var key=JSON.stringify([state,columns,details.total||0]);
            if(seen[key])return;
            if(state==='partial'){
                console.warn('[IDCC] 部分欄位尚未提供，目前以空值顯示。缺少：'+(columns.length?columns.join(', '):'未收到欄位明細'),{missingColumns:columns,total:details.total||columns.length});
                if(details.total>columns.length)console.warn('[IDCC] 欄位清單過長，僅顯示 '+columns.length+' / '+details.total+' 個項目。');
                seen[key]=true;
            }
            else if(state==='empty'){console.info('[IDCC] 目前尚無對應資料，請先同步或匯入資料。');seen[key]=true;}
        }
        window.__idccDataStateConsole=notice;
        var open=XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open=function(){
            this.addEventListener('load',function(){
                var details={};
                try{
                    var encoded=this.getResponseHeader('X-IDCC-Missing-Columns');
                    if(encoded)details=JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(encoded),function(c){return c.charCodeAt(0);})));
                }catch(error){ /* The state remains useful when an older server omits details. */ }
                notice(this.getResponseHeader('X-IDCC-Data-State'),details);
            });
            return open.apply(this,arguments);
        };
    }
    window.__idccDataStateConsole(initial.state,initial.details);
})(__INITIAL_STATE__);</script>
JS;
        $script=str_replace('__INITIAL_STATE__',$initial,$script);
        return preg_replace_callback('/<body\b[^>]*>/i',static fn($match)=>$match[0].$script,$body,1);
    });
}
