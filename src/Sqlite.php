<?php
declare(strict_types=1);
namespace SQLite;
use Wasm\Module;
final class Sqlite{
	private string$close_export;
	public static function create(?\Wasm\Runtime$engine=null,?callable$factory=null):self{
		if($engine!==null&&$factory!==null){
			throw new \InvalidArgumentException('Pass either engine or factory, not both');
		}
		if($factory!==null){
			$module=SqliteEmscripten::instantiate($factory);
		}else{
			$engine??=new \Wasm\Runtime();
			$module=SqliteEmscripten::instantiate(fn($imports)=>$engine->load(__DIR__.'/../sqlite3.wasm',$imports));
		}
		return new self($module);
	}
	private function __construct(private Module$module){
		$exports=array_column($module->inspect()['exports'],null,'name');
		$this->close_export=isset($exports['sqlite3_close'])?'sqlite3_close':'sqlite3_close_v2';
		foreach(['sqlite3_malloc','sqlite3_free','sqlite3_open',$this->close_export,'sqlite3_prepare_v2','sqlite3_bind_parameter_count','sqlite3_bind_null','sqlite3_bind_int64','sqlite3_bind_double','sqlite3_bind_text','sqlite3_bind_blob','sqlite3_step','sqlite3_finalize','sqlite3_column_count','sqlite3_column_name','sqlite3_column_type','sqlite3_column_int64','sqlite3_column_double','sqlite3_column_text','sqlite3_column_blob','sqlite3_column_bytes','sqlite3_changes','sqlite3_serialize','sqlite3_deserialize']as$name){
			if(!isset($exports[$name])){
				throw new \RuntimeException('Missing SQLite export: '.$name);
			}
		}
	}
	public function open(?string$path=null):Database{
		return new Database($this->module,$this->close_export,$path);
	}
}
