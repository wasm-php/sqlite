<?php
declare(strict_types=1);
require getenv('SQLITE_TEST_AUTOLOAD')?:__DIR__.'/../vendor/autoload.php';
$path=sys_get_temp_dir().'/wasm-sqlite-'.bin2hex(random_bytes(6)).'.sqlite';
try{
	$db=SQLite\Sqlite::open($path,new Wasm\Runtime($argv[1]??null));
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
	$db=SQLite\Sqlite::open($path,new Wasm\Runtime($argv[1]??null));
	try{
		if($db->query('SELECT total FROM items WHERE id=?',[2])!==[['total'=>40]]){
			throw new RuntimeException('Reload');
		}
		if($db->exec('DELETE FROM items WHERE id=?',[1])!==1){
			throw new RuntimeException('Changes');
		}
		$db->save();
	}finally{
		$db->close();
	}
	echo"SQLite smoke passed\n";
}finally{
	if(is_file($path)){
		unlink($path);
	}
}
