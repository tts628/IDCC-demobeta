<?php
declare(strict_types=1);
namespace Config;

final class PgStatement extends \PDOStatement
{
    protected function __construct(){}
    public function execute(?array $params=null):bool
    {
        if($params!==null){
            foreach($params as$key=>$value){
                $parameter=is_int($key)?$key+1:$key;
                if($value instanceof \DateTimeInterface)$value=$value->format('Y-m-d H:i:s.u');
                $binary=is_resource($value)||(is_string($value)&&(str_contains($value,"\0")||preg_match('//u',$value)!==1));
                $type=$binary?\PDO::PARAM_LOB:($value===null?\PDO::PARAM_NULL:(is_int($value)?\PDO::PARAM_INT:(is_bool($value)?\PDO::PARAM_BOOL:\PDO::PARAM_STR)));
                $this->bindValue($parameter,$value,$type);
            }
            $ok=parent::execute();
        }else{$ok=parent::execute();}
        if($ok&&$this->columnCount()>0&&$this->rowCount()===0)$GLOBALS['IDCC_PG_EMPTY_RESULT']=true;
        return $ok;
    }
}

/** PostgreSQL PDO with T-SQL translation, used only by the primary IDCC profile. */
class PgConnection extends \PDO
{
    public function __construct(string $dsn,?string $username=null,?string $password=null,?array $options=null)
    {
        parent::__construct($dsn,$username,$password,$options);
        $this->setAttribute(\PDO::ATTR_STATEMENT_CLASS,[PgStatement::class,[]]);
        $timezone=getenv('TZ')?:'Asia/Taipei';
        try{new \DateTimeZone($timezone);}catch(\Throwable $e){$timezone='Asia/Taipei';}
        parent::exec('SET TIME ZONE '.$this->quote($timezone));
    }
    private ?array $catalogCache=null;
    private $translator=null;
    private array $pipes=[],$translated=[];
    public function catalog():array
    {
        if($this->catalogCache!==null)return $this->catalogCache;
        $rows=parent::query("SELECT n.nspname AS schema,c.relname AS name,a.attname AS column,pg_catalog.format_type(a.atttypid,a.atttypmod) AS type FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid=c.oid AND a.attnum>0 AND NOT a.attisdropped WHERE n.nspname IN ('public','spc','information_schema') AND c.relkind IN ('r','v','m') ORDER BY n.nspname,c.relname,a.attnum")->fetchAll(\PDO::FETCH_ASSOC);
        $catalog=[];foreach($rows as$r){$key=$r['schema'].'.'.$r['name'];$catalog[$key]??=['schema'=>$r['schema'],'name'=>$r['name'],'columns'=>[]];if($r['column']!==null)$catalog[$key]['columns'][]=['name'=>$r['column'],'type'=>$r['type']];}
        return $this->catalogCache=array_values($catalog);
    }
    public function translate(string $sql):string
    {
        if(isset($this->translated[$sql]))return $this->translated[$sql];
        $initial=false;
        if(!is_resource($this->translator)){
            $python=getenv('IDCC_SQL_PYTHON')?:'/opt/idcc/sql-tools/bin/python';
            $this->translator=proc_open([$python,__DIR__.'/translate_sql.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','a']],$this->pipes);
            if(!is_resource($this->translator))throw new \RuntimeException('PostgreSQL query translator is unavailable. Rebuild the web image.');
            $initial=true;
        }
        $request=['sql'=>$sql];if($initial)$request['catalog']=$this->catalog();
        $payload=json_encode($request,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        for($offset=0;$offset<strlen($payload);){$written=@fwrite($this->pipes[0],substr($payload,$offset));if(!$written)throw new \RuntimeException('SQL_TRANSLATION_FAILED: query translator stopped.');$offset+=$written;}
        fflush($this->pipes[0]);
        $line=fgets($this->pipes[1]);$result=json_decode($line?:'{}',true);
        if(!($result['ok']??false))throw new \RuntimeException(($result['code']??'SQL_TRANSLATION_FAILED').': PostgreSQL query could not be prepared. Run the application schema setup or check the compatibility report.');
        if(!empty($result['missing_columns']))$GLOBALS['IDCC_PG_MISSING_COLUMNS']=array_unique(array_merge($GLOBALS['IDCC_PG_MISSING_COLUMNS']??[],$result['missing_columns']));
        return $this->translated[$sql]=$result['sql'];
    }
    public function prepare(string $query,array $options=[]):\PDOStatement|false{return parent::prepare($this->translate($query),$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):\PDOStatement|false
    {
        $query=$this->translate($query);
        $stmt=$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
        if($stmt&&$stmt->columnCount()>0&&$stmt->rowCount()===0)$GLOBALS['IDCC_PG_EMPTY_RESULT']=true;
        return $stmt;
    }
    public function exec(string $statement):int|false{return parent::exec($this->translate($statement));}
    public function __destruct(){foreach($this->pipes as$p)if(is_resource($p))fclose($p);if(is_resource($this->translator))proc_close($this->translator);}
}
