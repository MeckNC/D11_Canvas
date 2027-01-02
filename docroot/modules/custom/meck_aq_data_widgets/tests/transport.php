<?php
use Drupal\meck_aq_data_widgets\Feed;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
class Clock implements \Drupal\Component\Datetime\TimeInterface {
 public function __construct(public int $t=1800000000){} public function getRequestTime():int{return $this->t;}public function getCurrentTime():int{return $this->t;}public function getRequestMicroTime():float{return $this->t;}public function getCurrentMicroTime():float{return $this->t;}
}
test('feed cache, stale, backoff and expiry',function(){
 $clock=new Clock();$cache=new \Drupal\Core\Cache\MemoryBackend($clock);
 $mock=new MockHandler([new Response(200,[],'{"rows":[]}'),new Response(503),new Response(503)]);
 $f=new Feed(new Client(['handler'=>HandlerStack::create($mock)]),$cache,$clock);
 eq($f->get('aqi')['state'],'ok');eq($f->get('aqi')['state'],'ok');eq(count($mock),2);
 $clock->t+=1000;eq($f->get('aqi')['state'],'stale');eq($f->get('aqi')['state'],'stale');eq(count($mock),1);
 $clock->t+=22000;eq($f->get('aqi')['state'],'unavailable');
});
test('feed only fixed source names, no arbitrary URL',function(){
 $c=new Clock();$f=new Feed(new Client(['handler'=>HandlerStack::create(new MockHandler([]))]),new \Drupal\Core\Cache\MemoryBackend($c),$c);
 eq($f->get('https://evil.test')['state'],'unconfigured');
});
test('feed rejects malformed, redirect and oversized responses',function(){
 foreach([new Response(200,[],'{broken'),new Response(302),new Response(200,[],str_repeat(' ',270000))] as $r){$c=new Clock();$f=new Feed(new Client(['handler'=>HandlerStack::create(new MockHandler([$r]))]),new \Drupal\Core\Cache\MemoryBackend($c),$c);eq($f->get('aqi')['state'],'unavailable');}
});

test('weather works by default using existing exact seasonal request and real fixture',function(){
 $c=new Clock(strtotime('2026-11-07 13:28 America/New_York'));
 $history=[];$stack=HandlerStack::create(new MockHandler([new Response(200,[],file_get_contents(__DIR__.'/fixtures/weather-original.json'))]));$stack->push(\GuzzleHttp\Middleware::history($history));
 $f=new Feed(new Client(['handler'=>$stack]),new \Drupal\Core\Cache\MemoryBackend($c),$c);
 $r=$f->get('weather');eq($r['state'],'ok');$w=\Drupal\meck_aq_data_widgets\Data::weather($r['raw']);
 eq($w['Temperature']['value'],'63.7 °F');eq($w['Pressure']['value'],'742 mmHg');eq($w['Precipitation']['value'],'0 mm');eq($w['Humidity']['value'],'41%');eq($w['Wind speed']['value'],'4 mph');eq($w['Wind direction']['value'],'NNE (32°)');eq($w['Solar radiation']['value'],'640 W/m²');
 parse_str($history[0]['request']->getUri()->getQuery(),$q);eq($q['table'],'Reporting.ReadingAverageDataFull');
 if(!str_contains($q['parameters'],"GETDATE()) - 1,"))throw new Exception('wrong standard-time branch');
 eq(\Drupal\meck_aq_data_widgets\Data::sourceTime($r['raw']),'Nov. 7, 2026, noon');
});
test('summer uses exact existing minus2 branch, not visitor timezone',function(){
 $c=new Clock(strtotime('2026-07-07 13:28 America/New_York'));$h=[];$s=HandlerStack::create(new MockHandler([new Response(200,[],'{"rows":[]}')]));$s->push(\GuzzleHttp\Middleware::history($h));
 $f=new Feed(new Client(['handler'=>$s]),new \Drupal\Core\Cache\MemoryBackend($c),$c);eq($f->get('weather')['state'],'ok');parse_str($h[0]['request']->getUri()->getQuery(),$q);if(!str_contains($q['parameters'],"GETDATE()) - 2,"))throw new Exception('wrong daylight branch');
});
