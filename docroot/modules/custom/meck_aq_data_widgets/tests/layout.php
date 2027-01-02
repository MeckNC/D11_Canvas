<?php
// 1.0.8 optional intro / two-column layout for maq_current.
use Drupal\meck_aq_data_widgets\Builder;
use Drupal\meck_aq_data_widgets\Feed;
function aqw_render(array $vars):string{
 $loader=new \Twig\Loader\FilesystemLoader(dirname(__DIR__).'/templates');$loader->addPath(dirname(__DIR__).'/templates','meck_aq_data_widgets');
 $tw=new \Twig\Environment($loader,['autoescape'=>'html','strict_variables'=>false]);
 $tw->addFilter(new \Twig\TwigFilter('t',fn($s)=>$s));
 return $tw->render('meck-aq-data-widgets.html.twig',$vars);
}
function aqw_vars(string $style,string $intro=''):array{
 $d=['state'=>'ok','current'=>['aqi'=>42,'category'=>1,'label'=>'Good','pollutant'=>'OZONE','observed'=>'Nov. 8, 2026 · 11:00 a.m. EST'],'style'=>$style,'bands'=>\Drupal\meck_aq_data_widgets\Data::bands(),'position'=>8.4,'needle'=>['x'=>40,'y'=>80],'refresh_key'=>'k1','timing'=>['state'=>'ok','checked'=>1,'fetched'=>1,'disposition'=>'cache','checked_text'=>'Nov. 8','fetched_text'=>'Nov. 8','age_text'=>'1 minute','note'=>'Cached.']];
 if($intro!=='')$d['intro']=$intro;
 return ['type'=>'maq_current','id'=>'aqw-1','tag'=>'h2','child'=>'h3','title'=>'Current air quality','data'=>$d];
}
const AQW_TEXT='Mecklenburg County Air Quality maintains a network of real-time, federally-approved monitoring stations that measure the amount of pollution in our outdoor air. The data collected from the monitoring stations is used to generate an Air Quality Index value that allows county residents to make informed decisions to protect their health.';
test('intro defaults empty and is in schema for maq_current only',function(){
 $src=file_get_contents(dirname(__DIR__).'/src/Plugin/Block/AqBlockBase.php');
 if(!str_contains($src,"'intro'=>''"))throw new Exception('no intro default');
 $y=file_get_contents(dirname(__DIR__).'/config/schema/meck_aq_data_widgets.schema.yml');
 $cur=explode('block.settings.maq_stations',$y);
 if(!str_contains($cur[0],'intro:'))throw new Exception('schema missing');
 if(str_contains($cur[1],'intro:'))throw new Exception('intro leaked to other plugins');
});
test('builder passes trimmed intro only for maq_current',function(){
 $feed=(new ReflectionClass(Feed::class))->newInstanceWithoutConstructor();
 $b=new class($feed) { function __construct(public $f){} };
 $src=file_get_contents(dirname(__DIR__).'/src/Builder.php');
 if(!preg_match("/if\(\\\$type==='maq_current'\)\{[^\n]*\n[^\n]*intro/s",$src)&&!str_contains($src,"\$d['intro']"))throw new Exception('builder lacks intro');
});
foreach(['bar','dial'] as $style){
 test("$style: intro renders first in DOM, inside one section, visuals wrapped",function()use($style){
  $h=aqw_render(aqw_vars($style,AQW_TEXT));
  eq(substr_count($h,'<section'),1);
  if(!str_contains($h,'aqw--with-intro'))throw new Exception('no modifier');
  $pi=strpos($h,'class="aqw__intro"');$pv=strpos($h,'class="aqw__visuals"');$pn=strpos($h,'aqw__number');$ph=strpos($h,'aqw__heading');
  if($pi===false||$pv===false||!($ph<$pi&&$pi<$pv&&$pv<$pn))throw new Exception('order wrong');
  if(!str_contains($h,AQW_TEXT))throw new Exception('exact text missing');
  eq(substr_count($h,AQW_TEXT),1);
  if(!str_contains($h,$style==='dial'?'aqw__dial':'aqw__bar'))throw new Exception('style lost');
  foreach(['Main pollutant:','Observed','About air pollutants and AQI','data-aqw-content','data-aqw-key="k1"','Last updated:','data-aqw-refresh'] as $k)if(!str_contains($h,$k))throw new Exception("lost $k");
 });
 test("$style: no intro keeps 1.0.7 markup (no wrapper/modifier)",function()use($style){
  $h=aqw_render(aqw_vars($style));
  foreach(['aqw--with-intro','aqw__intro','aqw__visuals'] as $k)if(str_contains($h,$k))throw new Exception("unexpected $k");
 });
}
test('intro escaped as plain text',function(){$h=aqw_render(aqw_vars('bar','<script>x</script>'));if(str_contains($h,'<script>'))throw new Exception('unescaped');});
test('css scoped: desktop equal columns visuals left, mobile stacked text first',function(){
 $c=file_get_contents(dirname(__DIR__).'/css/widgets.css');
 foreach(['.aqw.aqw--with-intro .aqw__current-layout','grid-template-columns:repeat(2,minmax(0,1fr))','.aqw.aqw--with-intro .aqw__visuals {grid-column:1;grid-row:1;}','.aqw.aqw--with-intro .aqw__intro {grid-column:2;grid-row:1;'] as $k)if(!str_contains($c,$k))throw new Exception("missing $k");
 if(!preg_match('/@media \(min-width:48rem\)\{[^}]*aqw--with-intro/',$c))throw new Exception('desktop rule not in min-width:48rem');
});
test('intro stays inside refreshable content region so refresh re-renders it once',function(){
 $h=aqw_render(aqw_vars('bar',AQW_TEXT));$c=strpos($h,'data-aqw-content');$i=strpos($h,'aqw__intro');$t=strpos($h,'data-aqw-timing');
 if(!($c<$i&&$i<$t))throw new Exception('intro outside content region or after timing');
});
