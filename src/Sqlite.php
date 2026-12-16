<?php
declare(strict_types=1);
namespace SQLite;
use Wasm\Module;
final class Sqlite{
	private const MAX_SNAPSHOT=16777216;
	private int$db=0;
	private string$close_export;
	private ?string$path=null;
	public static function open(?string$path=null,?\Wasm\Runtime$runtime=null):self{
		if($path===''){
			throw new \InvalidArgumentException('SQLite path required');
		}
		$runtime??=new \Wasm\Runtime();
		$module=SqliteEmscripten::instantiate(fn($imports)=>$runtime->load(__DIR__.'/../sqlite3.wasm',$imports));
		$db=new self($module);
		$db->path=$path;
		try{
			if($path!==null){
				if(is_file($path)){
					$db->load($path);
				}elseif(file_exists($path)){
					throw new \RuntimeException('SQLite path is not a file');
				}
			}
		}catch(\Throwable$e){
			try{
				$db->close();
			}catch(\Throwable){
			}
			throw$e;
		}
		return$db;
	}
	private function __construct(private Module$module){
		$exports=array_column($module->inspect()['exports'],null,'name');
		$this->close_export=isset($exports['sqlite3_close'])?'sqlite3_close':'sqlite3_close_v2';
		foreach(['sqlite3_malloc','sqlite3_free','sqlite3_open',$this->close_export,'sqlite3_prepare_v2','sqlite3_bind_parameter_count','sqlite3_bind_null','sqlite3_bind_int64','sqlite3_bind_double','sqlite3_bind_text','sqlite3_bind_blob','sqlite3_step','sqlite3_finalize','sqlite3_column_count','sqlite3_column_name','sqlite3_column_type','sqlite3_column_int64','sqlite3_column_double','sqlite3_column_text','sqlite3_column_blob','sqlite3_column_bytes','sqlite3_changes','sqlite3_serialize','sqlite3_deserialize']as$name){
			if(!isset($exports[$name])){
				throw new \RuntimeException('Missing SQLite export: '.$name);
			}
		}
		$p=$this->alloc(4);
		try{
			$module->memory()->write($p,pack('V',0));
			$rc=$this->with_string(':memory:',fn($s)=>$module->invoke('sqlite3_open',[$s,$p]));
			$this->db=$this->ptr($p);
			if($rc!==0||!$this->db){
				$this->close();
				throw new \RuntimeException('SQLite open failed: '.$rc);
			}
		}finally{
			$module->invoke('sqlite3_free',[$p]);
		}
	}
	private function alloc(int$n):int{
		$p=$this->module->invoke('sqlite3_malloc',[$n]);
		if(!is_int($p)||$p<=0){
			throw new \RuntimeException('SQLite allocation failed');
		}
		return$p;
	}
	private function ptr(int$p):int{
		return unpack('V',$this->module->memory()->read($p,4))[1];
	}
	private function with_string(string$s,callable$fn):mixed{
		if(str_contains($s,"\0")){
			throw new \InvalidArgumentException('Embedded NUL');
		}
		$p=$this->alloc(strlen($s)+1);
		try{
			$this->module->memory()->write($p,$s."\0");
			return$fn($p);
		}finally{
			$this->module->invoke('sqlite3_free',[$p]);
		}
	}
	public function query(string$sql,array$params=[],int$max_rows=10000):array{
		return$this->execute($sql,$params,true,$max_rows);
	}
	public function exec(string$sql,array$params=[]):int{
		return$this->execute($sql,$params,false,0);
	}
	private function execute(string$sql,array$params,bool$fetch,int$max_rows):mixed{
		if(!array_is_list($params)){
			throw new \InvalidArgumentException("Parameters must be a positional list");
		}
		if(!$this->db){
			throw new \RuntimeException('SQLite connection closed');
		}
		if($max_rows<0){
			throw new \InvalidArgumentException('Negative row limit');
		}
		$m=$this->module;
		return$this->with_string($sql,function($s)use($m,$sql,$params,$fetch,$max_rows){
			$p=$this->alloc(8);
			$stmt=0;
			try{
				$m->memory()->write($p,str_repeat("\0",8));
				$rc=$m->invoke('sqlite3_prepare_v2',[$this->db,$s,strlen($sql)+1,$p,$p+4]);
				$stmt=$this->ptr($p);
				if($rc!==0){
					throw new \RuntimeException('SQLite prepare failed: '.$rc);
				}
				$tail=$this->ptr($p+4);
				if($tail<$s||$tail>$s+strlen($sql)||trim(substr($sql,$tail-$s))!==''){
					throw new \RuntimeException('Only one SQL statement supported');
				}
				if(!$stmt){
					if($params){
						throw new \InvalidArgumentException("No statement to bind");
					}
					return$fetch?[]:0;
				}
				if($m->invoke('sqlite3_bind_parameter_count',[$stmt])!==count($params)){
					throw new \InvalidArgumentException("Parameter count mismatch");
				}
				foreach($params as$i=>$value){
					$this->bind($stmt,$i+1,$value);
				}
				if(!$fetch){
					do{
						$rc=$m->invoke('sqlite3_step',[$stmt]);
					}while($rc===100);
					if($rc!==101){
						throw new \RuntimeException('SQLite step failed: '.$rc);
					}
					return$m->invoke('sqlite3_changes',[$this->db]);
				}
				$rows=[];
				$n=$m->invoke('sqlite3_column_count',[$stmt]);
				$names=[];
				for($i=0;$i<$n;$i++){
					$names[$i]=$this->column_name($stmt,$i);
				}
				while(($rc=$m->invoke('sqlite3_step',[$stmt]))===100){
					if(count($rows)>=$max_rows){
						throw new \RuntimeException('SQLite row limit exceeded');
					}
					$row=[];
					for($i=0;$i<$n;$i++){
						$t=$m->invoke('sqlite3_column_type',[$stmt,$i]);
						$row[$names[$i]]=match($t){
							1=>$m->invoke('sqlite3_column_int64',[$stmt,$i]),2=>$m->invoke('sqlite3_column_double',[$stmt,$i]),3,4=>$this->column_bytes($stmt,$i,$t),5=>null,default=>throw new \RuntimeException('Unknown SQLite column type'),
						};
					}
					$rows[]=$row;
				}
				if($rc!==101){
					throw new \RuntimeException('SQLite step failed: '.$rc);
				}
				return$rows;
			}finally{
				try{
					if($stmt){
						$m->invoke('sqlite3_finalize',[$stmt]);
					}
				}finally{
					$m->invoke('sqlite3_free',[$p]);
				}
			}
		});
	}
	public function transaction(callable$fn):mixed{
		$this->exec('BEGIN');
		try{
			$result=$fn($this);
			$this->exec('COMMIT');
			return$result;
		}catch(\Throwable$e){
			try{
				$this->exec('ROLLBACK');
			}catch(\Throwable$rollback){
				throw new \RuntimeException('Rollback failed: '.$rollback->getMessage(),0,$e);
			}
			throw$e;
		}
	}
	private function bind(int$stmt,int$index,mixed$value):void{
		$m=$this->module;
		if($value===null){
			$rc=$m->invoke('sqlite3_bind_null',[$stmt,$index]);
		}elseif(is_int($value)){
			$rc=$m->invoke('sqlite3_bind_int64',[$stmt,$index,$value]);
		}elseif(is_float($value)){
			$rc=$m->invoke('sqlite3_bind_double',[$stmt,$index,$value]);
		}elseif(is_string($value)||$value instanceof SqliteBlob){
			$blob=$value instanceof SqliteBlob;
			$bytes=$blob?$value->bytes:$value;
			$p=$this->alloc(strlen($bytes)+1);
			try{
				$m->memory()->write($p,$bytes."\0");
				$rc=$m->invoke($blob?'sqlite3_bind_blob':'sqlite3_bind_text',[$stmt,$index,$p,strlen($bytes),-1]);
			}finally{
				$m->invoke('sqlite3_free',[$p]);
			}
		}else{
			throw new \InvalidArgumentException('Unsupported SQLite parameter type');
		}
		if($rc!==0){
			throw new \RuntimeException('SQLite bind failed: '.$rc);
		}
	}
	private function column_name(int$stmt,int$i):string{
		$p=$this->module->invoke('sqlite3_column_name',[$stmt,$i]);
		$m=$this->module->memory();
		if(!is_int($p)||$p<=0||$p>=$m->size()*65536){
			throw new \RuntimeException('Invalid SQLite column name');
		}
		$s=$m->read($p,min(4096,$m->size()*65536-$p));
		$end=strpos($s,"\0");
		if($end===false){
			throw new \RuntimeException('Unterminated SQLite column name');
		}
		return substr($s,0,$end);
	}
	private function column_bytes(int$stmt,int$i,int$type):string{
		$p=$this->module->invoke($type===3?'sqlite3_column_text':'sqlite3_column_blob',[$stmt,$i]);
		$n=$this->module->invoke('sqlite3_column_bytes',[$stmt,$i]);
		if($n===0){
			return'';
		}
		if(!$p||$n<0){
			throw new \RuntimeException('Invalid SQLite column buffer');
		}
		return$this->module->memory()->read($p,$n);
	}
	private function snapshot_ready(string$export):void{
		if(!$this->db){
			throw new \RuntimeException('SQLite connection closed');
		}
		if(!in_array($export,array_column($this->module->inspect()['exports'],'name'),true)){
			throw new \RuntimeException('Missing SQLite export: '.$export);
		}
	}
	private function serialize():string{
		$this->snapshot_ready('sqlite3_serialize');
		$m=$this->module;
		$size=$this->alloc(8);
		$data=0;
		try{
			$m->memory()->write($size,str_repeat("\0",8));
			$data=$this->with_string('main',fn($schema)=>$m->invoke('sqlite3_serialize',[$this->db,$schema,$size,0]));
			$n=unpack('P',$m->memory()->read($size,8))[1];
			if(!$data||$n<0||$n>self::MAX_SNAPSHOT){
				throw new \RuntimeException('Invalid or oversized SQLite snapshot');
			}
			return$m->memory()->read($data,$n);
		}finally{
			try{
				if($data){
					$m->invoke('sqlite3_free',[$data]);
				}
			}finally{
				$m->invoke('sqlite3_free',[$size]);
			}
		}
	}
	private function deserialize(string$bytes):void{
		$this->snapshot_ready('sqlite3_deserialize');
		$n=strlen($bytes);
		if($n===0||$n>self::MAX_SNAPSHOT||$n>2147483647){
			throw new \InvalidArgumentException('Invalid snapshot size');
		}
		$m=$this->module;
		$this->with_string('main',function($schema)use($m,$bytes,$n){
			$p=$this->alloc($n);
			$transferred=false;
			try{
				$m->memory()->write($p,$bytes);
				// FREEONCLOSE | RESIZEABLE: SQLite owns the buffer even on a returned error.
				$transferred=true;
				$rc=$m->invoke('sqlite3_deserialize',[$this->db,$schema,$p,$n,$n,3]);
				if($rc!==0){
					throw new \RuntimeException('SQLite deserialize failed: '.$rc);
				}
			}finally{
				if(!$transferred){
					$m->invoke('sqlite3_free',[$p]);
				}
			}
		});
	}
	private function load(string$path):void{
		$bytes=file_get_contents($path,false,null,0,self::MAX_SNAPSHOT+1);
		if($bytes===false){
			throw new \RuntimeException('Snapshot read failed');
		}
		$this->deserialize($bytes);
	}
	public function save(?string$path=null):void{
		$target=$path??$this->path;
		if($target===null||$target===''){
			throw new \InvalidArgumentException('Snapshot path required');
		}
		$bytes=$this->serialize();
		$tmp=tempnam(dirname($target),'.wasm-sqlite-');
		if($tmp===false){
			throw new \RuntimeException('Snapshot temporary file failed');
		}
		try{
			if(file_put_contents($tmp,$bytes)!==strlen($bytes)||!rename($tmp,$target)){
				throw new \RuntimeException('Snapshot write failed');
			}
		}finally{
			if(is_file($tmp)){
				unlink($tmp);
			}
		}
		$this->path=$target;
	}
	public function close():void{
		if($this->db){
			$rc=$this->module->invoke($this->close_export,[$this->db]);
			if($rc!==0){
				throw new \RuntimeException('SQLite close failed: '.$rc);
			}
			$this->db=0;
		}
	}
}
