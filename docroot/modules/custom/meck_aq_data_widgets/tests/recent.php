<?php
// 1.0.11 Recent AQI calendar + Highest Daily AQIs (maq_recent).
use Drupal\meck_aq_data_widgets\Recent;
use Drupal\meck_aq_data_widgets\RecentFeed;
$fx=fn($f)=>json_decode(file_get_contents(__DIR__.'/fixtures/'.$f),TRUE);
test('recent: strict date validation rejects malicious/invalid/future',function(){
 $today='2026-11-08';
 eq(Recent::date('2026-11-07',$today),'2026-11-07');
 foreach(["2026-11-07' or 1=1--","2026-11-07 order by 1","2026-02-30","2025-02-29","2026-13-01","2026-1-7","20261107","","2026-11-07\n","2026-11-09","2013-12-31",' 2026-11-07','２０２６-11-07'] as $bad)eq(Recent::date($bad,$today),NULL);
 eq(Recent::date('2024-02-29',$today),'2024-02-29');eq(Recent::date('2014-01-01',$today),'2014-01-01');eq(Recent::date(['x'],$today),NULL);
 eq(Recent::month('2026-11',$today),'2026-11');eq(Recent::month('2026-12',$today),NULL);eq(Recent::month('2013-12',$today),NULL);eq(Recent::month("2026-11'",$today),NULL);
});
test('recent: index normalizes, skips blank/invalid, no invented zero, latest',function()use($fx){
 $i=Recent::index($fx('recent-index-public-subset.json'),'2026-11-08');
 if(isset($i['']))throw new Exception('blank row kept');
 eq($i['2026-11-07']['aqi'],34);eq($i['2026-11-07']['category'],1);eq($i['2026-11-07']['label'],'Good');eq($i['2026-11-07']['pollutant'],'PM2.5');
 eq(Recent::latest($i),'2026-11-07');
 $bad=Recent::index(['rows'=>[['row'=>['date'=>'2026-11-01','airqualityindex'=>'']],['row'=>['date'=>'2026-11-02','airqualityindex'=>'-1']],['row'=>['date'=>'2026-11-03','airqualityindex'=>'abc']],['row'=>['date'=>'2099-01-01','airqualityindex'=>'5']],['row'=>['date'=>"x' or 1=1",'airqualityindex'=>'5']],['row'=>['date'=>'2026-11-04','airqualityindex'=>'0','responsibleparametername'=>'O349']],'junk']],'2026-11-08');
 eq(array_keys($bad),['2026-11-04']);eq($bad['2026-11-04']['aqi'],0);
 eq(Recent::index(['rows'=>'broken'],'2026-11-08'),[]);eq(Recent::index(NULL,'2026-11-08'),[]);eq(Recent::latest([]),NULL);
});
test('recent: category mapping boundaries',function(){
 foreach([[0,1],[50,1],[51,2],[100,2],[101,3],[150,3],[151,4],[200,4],[201,5],[300,5],[301,6],[500,6],[650,6]] as [$a,$c])eq(Recent::category($a)['category'],$c);
 eq(Recent::category(101)['short'],'USG');eq(Recent::category(42)['abbr'],'Good');eq(Recent::category(75)['abbr'],'Mod');eq(Recent::category(250)['abbr'],'V Unh');eq(Recent::category(101)['label'],'Unhealthy for Sensitive Groups');
});
test('recent: day rows sorted desc, mapped, invalid dropped, no concentration',function()use($fx){
 $r=Recent::rows($fx('recent-day-2026-11-07-public.json'),'2026-11-07');
 if(count($r)<5)throw new Exception('few rows');
 eq($r[0]['site'],'Garinger');eq($r[0]['pollutant'],'PM2.5');eq($r[0]['aqi'],34);eq($r[0]['label'],'Good');
 for($k=1;$k<count($r);$k++)if($r[$k]['aqi']>$r[$k-1]['aqi'])throw new Exception('not sorted');
 if(array_key_exists('concentration',$r[0]))throw new Exception('concentration exposed');
 $x=Recent::rows(['rows'=>[['row'=>['date'=>'2026-11-07','sitename'=>'23_Garinger','responsibleparametername'=>'O349','airqualityindex'=>'12']],['row'=>['date'=>'2026-11-07','sitename'=>'26_Remount','responsibleparametername'=>'NO2-N500','airqualityindex'=>'40']],['row'=>['date'=>'2026-11-06','sitename'=>'26_Remount','responsibleparametername'=>'NO2','airqualityindex'=>'99']],['row'=>['date'=>'2026-11-07','sitename'=>'X','responsibleparametername'=>'NO2','airqualityindex'=>'']],['row'=>['date'=>'2026-11-07','sitename'=>'99_New Site','responsibleparametername'=>'??','responsibleaqiprogramname'=>'PM10','airqualityindex'=>'40']]]],'2026-11-07');
 eq(array_column($x,'site'),['New Site','Remount','Garinger']);eq($x[1]['pollutant'],'NO2');eq($x[0]['pollutant'],'PM10');
 // All valid ozone rows retained year-round (obsolete 02_O349 season filter not carried over).
 eq(count(Recent::rows(['rows'=>[['row'=>['date'=>'2016-12-01','sitename'=>'18_Garinger','responsibleparametername'=>'02_O349','airqualityindex'=>'30']],['row'=>['date'=>'2016-12-01','sitename'=>'23_Garinger','responsibleparametername'=>'O349','airqualityindex'=>'20']]]],'2016-12-01')),2);
 eq(count(Recent::rows(['rows'=>[['row'=>['date'=>'2016-07-01','sitename'=>'18_Garinger','responsibleparametername'=>'02_O349','airqualityindex'=>'30']]]],'2016-07-01')),1);
});
test('recent: helper site/pollutant mappings reused',function(){
 eq(Recent::site('27_Equipment Dr'),'I-85 Equipment Dr');eq(Recent::site('11_#11 Fire Station'),'#11 Fire Station');eq(Recent::site('UNIVERSITY MEADOWS'),'University Meadows');
 foreach(['1022_HR'=>'PM2.5','1020_PM10_STP'=>'PM10','SO2-43iQ'=>'SO2','CO-48i'=>'CO','O38HRCOR'=>'Ozone','NO2_T200U'=>'NO2'] as $k=>$v)eq(Recent::pollutant($k,''),$v);
});
test('recent: month grid boundaries, leap years, weekday, future, florence',function()use($fx){
 $i=Recent::index($fx('recent-index-public-subset.json'),'2026-11-08');
 $g=Recent::grid('2026-11',$i,'2026-11-07','2026-11-08');
 eq($g['weeks'][0][0]['day'],1);eq(count($g['weeks']),5);eq($g['weeks'][4][1]['day'],30);eq($g['weeks'][4][2],NULL);
 eq($g['weeks'][0][6]['selected'],TRUE);eq($g['weeks'][0][6]['aqi'],34);eq($g['weeks'][1][1]['future'],TRUE);eq($g['weeks'][1][0]['future'],FALSE);eq($g['weeks'][1][0]['aqi'],NULL);
 eq($g['prev'],'2026-10');eq($g['next'],NULL);eq($g['title'],'November 2026');
 $f=Recent::grid('2024-02',$i,'2024-02-29','2026-11-08');$last=NULL;foreach($f['weeks'] as $w)foreach($w as $c)if($c)$last=$c['day'];eq($last,29);eq($f['weeks'][0][4]['day'],1);eq($f['next'],'2024-03');
 eq(Recent::grid('2014-01',$i,'2014-01-01','2026-11-08')['prev'],NULL);eq(Recent::grid('2026-12',[],NULL,'2026-12-31')['prev'],'2026-11');
 $s=Recent::grid('2018-09',$i,'2018-09-14','2026-11-08');eq($s['weeks'][2][5]['outage'],TRUE);eq(Recent::outage('2018-09-17'),TRUE);eq(Recent::outage('2018-09-18'),FALSE);
 eq(Recent::grid('2023-02',[],NULL,'2026-11-08')['weeks'][4][2]['day'],28);
});
test('recent: feed bounded, caches per date, fixed query, failure fallback',function(){
 $c=new TimingClock();$cache=new \Drupal\Core\Cache\MemoryBackend($c);$hist=[];
 $mock=new \GuzzleHttp\Handler\MockHandler([new \GuzzleHttp\Psr7\Response(200,[],'{"rows":[{"row":{"date":"2026-11-07","airqualityindex":"34"}}]}'),new \GuzzleHttp\Psr7\Response(200,[],'{"rows":[]}'),new \GuzzleHttp\Psr7\Response(503),new \GuzzleHttp\Psr7\Response(200,[],'not json'),new \GuzzleHttp\Psr7\Response(302,['Location'=>'https://evil.example/']) ]);
 $stack=\GuzzleHttp\HandlerStack::create($mock);$stack->push(\GuzzleHttp\Middleware::history($hist));
 $f=new RecentFeed(new \GuzzleHttp\Client(['handler'=>$stack]),$cache,$c,new TimingLock());
 $r=$f->index();eq($r['state'],'ok');eq($r['timing']['fetched'],$c->t);
 $u=(string)$hist[0]['request']->getUri();if(!str_starts_with($u,'https://maps.mecklenburgcountync.gov/rest/v1/ws_aq_hdv.php?format=json'))throw new Exception($u);
 eq($hist[0]['options']['timeout'],5);eq($hist[0]['options']['allow_redirects'],FALSE);
 $f->index();eq(count($hist),1);
 $d=$f->day('2026-11-07');eq($d['state'],'ok');$q=urldecode((string)$hist[1]['request']->getUri());if(!str_contains($q,"parameters=date='2026-11-07' order by airqualityindex desc")||!str_contains($q,'table=highestdailyvalue'))throw new Exception($q);
 eq($f->day("2026-11-07' or 1=1")['state'],'invalid');eq(count($hist),2);
 $e=$f->day('2026-11-06');eq($e['state'],'unavailable');eq($e['raw'],NULL);
 $c->t+=301;eq($f->day('2026-11-05')['state'],'unavailable');$c->t+=301;eq($f->day('2026-11-04')['state'],'unavailable');
 $c->t+=900;$s=$f->index();eq(count($mock),0);eq($s['state'],'stale');eq($s['raw']['rows'][0]['row']['aqi']??$s['raw']['rows'][0]['row']['airqualityindex'],'34');
});
test('recent: template accessible structure, text not color-only, no verbose cache copy',function()use($fx){
 $i=Recent::index($fx('recent-index-public-subset.json'),'2026-11-08');$rows=Recent::rows($fx('recent-day-2026-11-07-public.json'),'2026-11-07');
 $t=\Drupal\meck_aq_data_widgets\Timing::view('ok',1800000000,1800000000,1800000060,'cache');
 $vars=['id'=>'aqr-1','tag'=>'h2','child'=>'h3','title'=>'Recent air quality','data'=>Recent::view($i,$rows,'2026-11-07','2026-11','2026-11-08','ok','ok',$t,'aqr-k')];
 $h=aqw_render_recent($vars);
 foreach(['AQI calendar','Highest Daily AQIs','Monitoring site','Pollutant','Air quality','AQI value','aria-current="true"','November 7, 2026: AQI 34, Good, selected','November 8, 2026: No data, today','aqr__dc-abbr','role="status"','type="date"','min="2014-01-01"','max="2026-11-08"','Data date:','Last updated:','scope="col"','aqr-cat-1','Previous month','No data','aqr_date=2026-11-06'] as $s)if(!str_contains($h,$s))throw new Exception('missing '.$s);
 foreach(['Retrieval age is not measurement age','15-minute cache','Observation times not shown','µg','ppb','parameterconcentration','Next month</a>'] as $s)if(str_contains($h,$s))throw new Exception('unexpected '.$s);
 if(str_contains($h,'aria-current="date"'))throw new Exception('selected is not current date');
 if(substr_count($h,'aria-current="true"')!==1)throw new Exception('one selected');
 if(str_contains($h,'aqr_date=2026-11-09'))throw new Exception('future link');
 $h2=aqw_render_recent(['data'=>Recent::view($i,[],'2018-09-14','2018-09','2026-11-08','ok','ok',$t,'k')]+$vars);if(!str_contains($h2,'Hurricane Florence'))throw new Exception('florence');
 $h3=aqw_render_recent(['data'=>Recent::view([],[],NULL,'2026-11','2026-11-08','unavailable','unavailable',\Drupal\meck_aq_data_widgets\Timing::view('unavailable',NULL,1800000000,1800000000,'failed'),'k')]+$vars);if(!str_contains($h3,'Recent AQI data unavailable'))throw new Exception('unavailable');if(preg_match('/aqr__number[^>]*>\s*0\s*</',$h3))throw new Exception('zero invented');
 $h4=aqw_render_recent(['data'=>Recent::view($i,[],'2026-11-07','2026-11','2026-11-08','ok','unavailable',$t,'k')]+$vars);if(!str_contains($h4,'Site readings for this date are unavailable'))throw new Exception('detail failure');
});
test('recent: block plugin, category, schema, library, version',function(){
 $b=dirname(__DIR__);$s=file_get_contents($b.'/src/Plugin/Block/RecentAqiBlock.php');
 if(!str_contains($s,"id: 'maq_recent'")||!str_contains($s,"category: new TranslatableMarkup('AQ Widgets')"))throw new Exception('plugin');
 if(!str_contains(file_get_contents($b.'/config/schema/meck_aq_data_widgets.schema.yml'),'block.settings.maq_recent:'))throw new Exception('schema');
 $l=file_get_contents($b.'/meck_aq_data_widgets.libraries.yml');if(!str_contains($l,'recent:')||str_contains($l,'jquery')||str_contains($l,'fullcalendar'))throw new Exception('lib');
 if(!str_contains(file_get_contents($b.'/meck_aq_data_widgets.info.yml'),"version: '1.0.13'"))throw new Exception('version');
});
test('recent: exchange artifacts decode with location_exchange rules; station IDs preserved',function(){
 $b=dirname(__DIR__);$lx=getenv('LX_SRC')?:'/workspace/location-exchange-100/modules/location_exchange/src/Exchange.php';
 if(!is_file($lx)){echo "SKIP exchange decode (location_exchange source not present)\n";return;}
 require_once $lx;
 $exp=file_get_contents($b.'/exchange/aq-stations-bundled-export.json');$d=\Drupal\location_exchange\Exchange::decode($exp);
 eq(array_column($d['locations'],'id'),array_keys(\Drupal\meck_aq_data_widgets\Geography::registry()));
 eq(\Drupal\location_exchange\Exchange::decode(json_encode($d))['locations'],$d['locations']);
 $z=file_get_contents($b.'/exchange/aq-stations-DESTRUCTIVE-empty-replacement.json');eq(\Drupal\location_exchange\Exchange::decode($z)['locations'],[]);if(!str_contains($z,'DESTRUCTIVE')||!str_contains(file_get_contents($b.'/exchange/README.md'),'full replacement'))throw new Exception('warning');if(is_file($b.'/exchange/aq-stations-blank-template.json'))throw new Exception('old blank');
 foreach(['{bad','{"schema_version":2,"dataset":"aq_stations","locations":[]}','{"schema_version":1,"dataset":"aq_recent","locations":[]}','{"schema_version":1,"dataset":"aq_stations","locations":[],"feed_url":"https://evil.example"}'] as $bad){try{\Drupal\location_exchange\Exchange::decode($bad);throw new Exception('accepted '.$bad);}catch(\InvalidArgumentException){}}
 $dup=json_decode($exp,TRUE);$dup['locations'][]=$dup['locations'][0];try{\Drupal\location_exchange\Exchange::decode(json_encode($dup));throw new Exception('dup');}catch(\InvalidArgumentException){}
 // Recent canonical site names match registry station IDs.
 foreach(['23_Garinger','26_Remount','25_Friendship Park','27_Equipment Dr','22_University Meadows'] as $s)$names[]=\Drupal\meck_aq_data_widgets\Recent::site($s);
 $ids=array_map('mb_strtolower',array_keys(\Drupal\meck_aq_data_widgets\Geography::registry()));$hit=array_filter($names,fn($n)=>in_array(mb_strtolower(\Drupal\meck_aq_data_widgets\Recent::STATION_ALIASES[$n]??$n),$ids,TRUE));
 if(count($hit)!==5)throw new Exception('registry ids not matched: '.json_encode($names).json_encode($ids));
});
test('recent: array/non-scalar query values cannot throw (read via all())',function(){
 $s=file_get_contents(dirname(__DIR__).'/src/Plugin/Block/RecentAqiBlock.php');if(str_contains($s,"->get('aqr_"))throw new Exception('InputBag::get throws on arrays');
 eq(Recent::date(['2026-11-07'],'2026-11-08'),NULL);eq(Recent::month(['2026-11'],'2026-11-08'),NULL);eq(Recent::date(20261107,'2026-11-08'),NULL);
});
