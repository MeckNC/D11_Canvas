<?php
// 1.0.10 candidate B (t1043u): combined maq_map frame + routine copy removal.
test('maq_map outer container gets .aqw-frame, widgets css attached, compact timing',function(){
 $s=file_get_contents(dirname(__DIR__).'/src/Builder.php');
 $m=substr($s,strpos($s,"if(\$type==='maq_map'){"));$m=substr($m,0,strpos($m,"\$level="));
 if(!str_contains($m,"'class'=>['aqw-frame']"))throw new Exception('no frame class');
 if(!str_contains($m,"'meck_aq_data_widgets/widgets'"))throw new Exception('widgets css not attached');
 if(!str_contains($m,"'#context'=>['timing'=>\$d['timing'],'compact'=>TRUE]"))throw new Exception('map timing not compact');
});
test('frame css mirrors .aqw border/radius/padding/background, no .aqw descendant rules',function(){
 $c=file_get_contents(dirname(__DIR__).'/css/widgets.css');
 foreach(['.aqw-frame {','border:1px solid #d5dbe3','border-radius:.6rem','padding:1.25rem','background:#fff'] as $k)if(!str_contains($c,$k))throw new Exception("missing $k");
 if(!preg_match('/@media \(max-width:47\.999rem\)\{\s*\.aqw-frame \{padding:\.875rem;margin-block:\.625rem;\}/',$c))throw new Exception('mobile padding not mirrored');
});
test('map meta (initial and refresh source) omits routine lines but keeps timestamps/notes',function(){
 $loader=new \Twig\Loader\FilesystemLoader(dirname(__DIR__).'/templates');$loader->addPath(dirname(__DIR__).'/templates','meck_aq_data_widgets');
 $tw=new \Twig\Environment($loader,['autoescape'=>'html']);$tw->addFilter(new \Twig\TwigFilter('t',fn($s)=>$s));
 foreach(['source','cache','backoff','failed'] as $disp){
  $t=\Drupal\meck_aq_data_widgets\Timing::view($disp==='failed'?'stale':'ok',1800000000,1800000000,1800000060,$disp);
  // Same inline template the Builder uses inside data-aqw-map-meta; readings.js swaps this server output on refresh.
  $h='<div data-aqw-map-meta>'.$tw->createTemplate("{% include '@meck_aq_data_widgets/readings-timing.html.twig' %}")->render(['timing'=>$t,'compact'=>true]).'</div>';
  foreach([AQW_S1,AQW_S2] as $x)if(str_contains($h,$x))throw new Exception("$disp has $x");
  if($disp==='source'&&str_contains($h,AQW_S0))throw new Exception('source note shown');
  if($disp!=='source'&&!str_contains($h,$t['note']))throw new Exception("$disp note lost");
  foreach(['Last updated:','data-aqw-timing','data-disposition="'.$disp.'"'] as $k)if(!str_contains($h,$k))throw new Exception("lost $k");
  if($disp==='failed'&&!str_contains($h,'Previously retrieved readings'))throw new Exception('stale lost');
 }
});
