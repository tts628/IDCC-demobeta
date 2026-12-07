<?php
declare(strict_types=1);
namespace Config\SqlBridge;
require_once __DIR__.'/PageRuntime.php';

// SQLSRV numeric values are documented constants; keep CLI tests independent of the extension.
(static function(){foreach(['SQLSRV_FETCH_NUMERIC'=>1,'SQLSRV_FETCH_ASSOC'=>2,'SQLSRV_FETCH_BOTH'=>3,'SQLSRV_SCROLL_NEXT'=>1,'SQLSRV_CURSOR_KEYSET'=>'keyset','SQLSRV_CURSOR_STATIC'=>'static','SQLSRV_CURSOR_CLIENT_BUFFERED'=>'buffered','SQLSRV_CURSOR_FORWARD'=>'forward','SQLSRV_ERR_ALL'=>0,'SQLSRV_ERR_ERRORS'=>1,'SQLSRV_ERR_WARNINGS'=>2]as$name=>$value)if(!defined($name))define($name,$value);})();

final class Connection
{
    public function __construct(public \PDO $pdo,public bool $datesAsStrings=false){}
}
final class Statement
{
    public array $rows=[],$metadata=[];public int $position=0,$rowCount=0;public bool $executed=false;
    public function __construct(public Connection $connection,public \PDOStatement $statement,public array $params=[],public bool $buffered=false){}
    public function run():bool
    {
        $values=[];foreach($this->params as$key=>$value){if(is_array($value))$value=$value[0]??null;if($value instanceof \DateTimeInterface)$value=$value->format('Y-m-d H:i:s.u');$values[$key]=$value;}
        $ok=$this->statement->execute($values);$this->rowCount=$this->statement->columnCount()?$this->statement->rowCount():0;$this->rows=$this->buffered&&$this->statement->columnCount()?$this->statement->fetchAll(\PDO::FETCH_ASSOC):[];$this->position=0;$this->executed=$ok;
        $this->metadata=[];for($i=0;$i<$this->statement->columnCount();$i++)$this->metadata[]=$this->statement->getColumnMeta($i)?:[];
        return $ok;
    }
}
function remember(\Throwable $error):void
{
    $state=$error instanceof \PDOException?(string)($error->errorInfo[0]??$error->getCode()):'HY000';
    $GLOBALS['IDCC_SQL_BRIDGE_ERRORS']=[['SQLSTATE'=>$state,'code'=>0,'message'=>$error instanceof \PDOException?'PostgreSQL query failed ('.$state.'). Check schema and query compatibility.':$error->getMessage()]];
}
function query($connection,string $sql,array $params=[],array $options=[])
{
    unset($GLOBALS['IDCC_SQL_BRIDGE_ERRORS']);
    if(!$connection instanceof Connection)return \sqlsrv_query($connection,$sql,$params,$options);
    try{$stmt=new Statement($connection,$connection->pdo->prepare($sql),$params,isset($options['Scrollable']));return $stmt->run()?$stmt:false;}catch(\Throwable$e){remember($e);return false;}
}
function prepare($connection,string $sql,array $params=[],array $options=[])
{
    unset($GLOBALS['IDCC_SQL_BRIDGE_ERRORS']);
    if(!$connection instanceof Connection)return \sqlsrv_prepare($connection,$sql,$params,$options);
    try{return new Statement($connection,$connection->pdo->prepare($sql),$params,isset($options['Scrollable']));}catch(\Throwable$e){remember($e);return false;}
}
function execute($stmt):bool
{
    unset($GLOBALS['IDCC_SQL_BRIDGE_ERRORS']);
    if(!$stmt instanceof Statement)return \sqlsrv_execute($stmt);
    try{return $stmt->run();}catch(\Throwable$e){remember($e);return false;}
}
function fetch_array($stmt,int $fetchType=SQLSRV_FETCH_BOTH,int $row=SQLSRV_SCROLL_NEXT,int $offset=0)
{
    if($stmt===false||$stmt===null)return false;
    if(!$stmt instanceof Statement)return \sqlsrv_fetch_array($stmt,$fetchType,$row,$offset);
    if($stmt->buffered){if($stmt->position>=count($stmt->rows))return null;$data=$stmt->rows[$stmt->position++];}
    else{$data=$stmt->statement->fetch(\PDO::FETCH_ASSOC);if($data===false)return null;$stmt->position++;}
    foreach($data as$key=>$value)if(is_resource($value))$data[$key]=stream_get_contents($value);
    if(!$stmt->connection->datesAsStrings)foreach($stmt->metadata as$meta){$name=$meta['name']??'';if(isset($data[$name])&&in_array($meta['native_type']??'',['timestamp','timestamptz','date','time','timetz'],true))$data[$name]=new \DateTime((string)$data[$name]);}
    if($fetchType===SQLSRV_FETCH_NUMERIC)return array_values($data);
    if($fetchType===SQLSRV_FETCH_ASSOC)return $data;
    return $data+array_values($data);
}
function num_rows($stmt){return $stmt instanceof Statement?$stmt->rowCount:\sqlsrv_num_rows($stmt);}
function free_stmt($stmt):bool{if(!$stmt instanceof Statement)return \sqlsrv_free_stmt($stmt);$stmt->rows=[];return $stmt->statement->closeCursor();}
function close($connection):bool{return $connection instanceof Connection?true:\sqlsrv_close($connection);}
function errors(?int $errorsOrWarnings=null)
{
    if(isset($GLOBALS['IDCC_SQL_BRIDGE_ERRORS']))return $GLOBALS['IDCC_SQL_BRIDGE_ERRORS'];
    return function_exists('sqlsrv_errors')?($errorsOrWarnings===null?\sqlsrv_errors():\sqlsrv_errors($errorsOrWarnings)):null;
}
function field_metadata($stmt)
{
    if(!$stmt instanceof Statement)return \sqlsrv_field_metadata($stmt);
    $types=['int8'=>-5,'int4'=>4,'int2'=>5,'bool'=>-7,'float8'=>8,'float4'=>7,'numeric'=>3,'timestamp'=>93,'timestamptz'=>-155,'date'=>91,'time'=>92,'bytea'=>-3,'uuid'=>-11];
    $out=[];foreach($stmt->metadata as$m)$out[]=['Name'=>$m['name'],'Type'=>$types[$m['native_type']??'']??-9,'Size'=>$m['len']??null,'Precision'=>$m['precision']??null,'Scale'=>null,'Nullable'=>true];return $out;
}

function start_session(array $options=[]):bool
{
    if(session_status()===PHP_SESSION_ACTIVE)return true;
    if(headers_sent())return false;
    return \session_start($options);
}
