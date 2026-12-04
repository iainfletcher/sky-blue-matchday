<?php
// FeedCache::refresh runs on every viewer's 5-second poll, so a poll that isn't due
// must cost one SELECT and no writes. Uses a stand-in for \XF::db().
$base=__DIR__.'/../upload/src/addons/Sbt/Matchday/Service/';
foreach (['PollBudget','ProviderBusy','Provider','MatchState','FeedCache'] as $class) require_once $base.$class.'.php';
use Sbt\Matchday\Service\FeedCache;
final class PollDb {
    public array $log=[]; public array $next=[]; private int $affected=0;
    public function fetchOne($sql,$args){$this->log[]='SELECT';$id=is_array($args)?$args[0]:$args;return array_key_exists($id,$this->next)?$this->next[$id]:false;}
    public function fetchRow($sql,$args){$this->log[]='SELECT';return false;}
    public function query($sql,$args=[]){
        $this->log[]=strtok($sql,' ');
        if (str_starts_with($sql,'INSERT IGNORE INTO xf_sbt_match_poll')) { $this->next[$args]??=0; }
        if (str_starts_with($sql,'UPDATE xf_sbt_match_poll SET next_poll=? WHERE fixture_id=? AND next_poll<=?')) {
            [$n,$id,$now]=$args; $this->affected=($this->next[$id]??PHP_INT_MAX)<=$now?1:0; if($this->affected)$this->next[$id]=$n;
        }
        return $this;
    }
    public function rowsAffected(){return $this->affected;}
}
final class XF { public static $db; public static function db(){return self::$db;} }
$n=0;
function check($actual,$expected,$label){global $n;if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));$n++;echo "PASS $label\n";}
XF::$db=$db=new PollDb();
$db->next[7]=2000;
(new FeedCache())->refresh(7,'key',1000);
check($db->log,['SELECT'],'poll not due: one read, no writes');
$db->log=[];
(new FeedCache())->refresh(0,'key',1000);(new FeedCache())->refresh(7,'',1000);
check($db->log,[],'no fixture or no key: no queries');
$db->log=[];
$keep=new ReflectionMethod(FeedCache::class,'keepPlayerStats');
$keep->invoke(new FeedCache(),7,['players'=>['1'=>[['id'=>3,'minutes'=>90,'rating'=>7.8,'goals'=>2,'assists'=>0]],'2'=>[['id'=>9,'minutes'=>12,'rating'=>null,'goals'=>0,'assists'=>0]]]],1000,1);
check($db->log,['INSERT'],'full-time player stats: configured team only, one upsert per player');
echo "$n feed cache checks passed\n";
