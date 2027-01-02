<?php
// 1.0.10: remove two boilerplate lines from maq_current only (t1042u).
const AQW_S1='Retrieval age is not measurement age. Refresh respects the 15-minute cache and five-minute failure backoff.';
const AQW_S0='Source checked; readings may be unchanged.';
const AQW_S2='Observation times not shown are not provided or unverified.';
function aqw_t(string $type,string $disp,string $state='ok'):string{
 $v=aqw_vars('bar',AQW_TEXT);$v['type']=$type;$v['data']['timing']['disposition']=$disp;$v['data']['timing']['state']=$state;
 $v['data']['timing']['note']=\Drupal\meck_aq_data_widgets\Timing::view($state,1800000000,1800000000,1800000060,$disp)['note'];
 if($type!=='maq_current'){unset($v['data']['intro']);$v['data']['rows']=[];}
 return aqw_render($v);
}
test('current: both lines absent (source disposition), timestamps and refresh kept',function(){
 $h=aqw_t('maq_current','source');
 foreach([AQW_S0,AQW_S1,AQW_S2] as $s)if(str_contains($h,$s))throw new Exception("still has: $s");
 foreach(['Last updated:','data-aqw-timing','data-disposition="source"','data-aqw-refresh','data-aqw-content',AQW_TEXT] as $k)if(!str_contains($h,$k))throw new Exception("lost $k");
});
test('no block shows technical wording to the public',function(){
 foreach(['maq_current','maq_stations','maq_weather'] as $t)foreach(['source','cache','backoff','failed','busy'] as $d){$h=aqw_t($t,$d);foreach([AQW_S0,AQW_S1,AQW_S2,'backoff.','cached results','Retrieval age','unverified'] as $s)if(str_contains($h,$s))throw new Exception("$t shows $s");}
 $h=aqw_t('maq_current','failed','stale');if(!str_contains($h,'These are earlier readings'))throw new Exception('stale label lost');
});
