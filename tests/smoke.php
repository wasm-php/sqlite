<?php
declare(strict_types=1);
require getenv('SQLITE_TEST_AUTOLOAD')?:__DIR__.'/../vendor/autoload.php';
$path=sys_get_temp_dir().'/wasm-sqlite-'.bin2hex(random_bytes(6)).'.sqlite';
$other_path=sys_get_temp_dir().'/wasm-sqlite-other-'.bin2hex(random_bytes(6)).'.sqlite';
try{
	SQLite\Sqlite::create(engine: new Wasm\Runtime(),factory: static fn()=>null);
	throw new RuntimeException('engine and factory conflict');
}catch(InvalidArgumentException){
}
$runtime=new Wasm\Runtime($argv[1]??null);
$engine=SQLite\Sqlite::create(engine: $runtime);
try{
	$db=$engine->open($path);
	try{
		$db->exec('CREATE TABLE items(id INTEGER PRIMARY KEY,total INTEGER,name TEXT,data BLOB)');
		$db->transaction(function($db){
			if($db->exec('INSERT INTO items VALUES (?,?,?,?)',[1,60,'first',new SQLite\SqliteBlob("\0\1")])!==1){
				throw new RuntimeException('Insert');
			}
			if($db->exec('INSERT INTO items VALUES (?,?,?,?)',[2,40,'second',null])!==1){
				throw new RuntimeException('Insert');
			}
		});
		if($db->query('SELECT id,total,name,data FROM items ORDER BY id')!==[
			['id'=>1,'total'=>60,'name'=>'first','data'=>"\0\1"],
			['id'=>2,'total'=>40,'name'=>'second','data'=>null],
		]){
			throw new RuntimeException('Query');
		}
		if($db->query('SELECT total FROM items WHERE id=?',[2])!==[['total'=>40]]){
			throw new RuntimeException('Parameters');
		}
		$db->save();
	}finally{
		$db->close();
	}
	$reloaded=$engine->open($path);
	try{
		if($reloaded->query('SELECT total FROM items WHERE id=?',[2])!==[['total'=>40]]){
			throw new RuntimeException('Reload');
		}
		if($reloaded->exec('DELETE FROM items WHERE id=?',[1])!==1){
			throw new RuntimeException('Changes');
		}
		$reloaded->save();
	}finally{
		$reloaded->close();
	}
	$other=$engine->open($other_path);
	$memory=$engine->open();
	try{
		$other->exec('CREATE TABLE other(value INTEGER)');
		$memory->exec('CREATE TABLE memory(value INTEGER)');
		$other->exec('INSERT INTO other VALUES (?)',[7]);
		if($other->query('SELECT value FROM other')!==[['value'=>7]]){
			throw new RuntimeException('Other database');
		}
		if($memory->query('SELECT name FROM sqlite_master WHERE type=?',['table'])!==[['name'=>'memory']]){
			throw new RuntimeException('Memory database isolation');
		}
		$other->save();
	}finally{
		$other->close();
		$memory->close();
	}
	echo"SQLite smoke passed\n";
}finally{
	foreach([$path,$other_path]as$file){
		if(is_file($file)){
			unlink($file);
		}
	}
}
