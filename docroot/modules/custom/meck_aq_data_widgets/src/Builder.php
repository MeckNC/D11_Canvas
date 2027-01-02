<?php
namespace Drupal\meck_aq_data_widgets;
use Drupal\Component\Utility\Html;
use Drupal\Core\Site\Settings;

/** Render-only view models with safe source gates. */
final class Builder {
 public function __construct(private Feed $feed, private ?\Drupal\Core\PageCache\ResponsePolicy\KillSwitch $killSwitch = NULL){}
 public function build(string $type,array $config):array {
  $this->killSwitch?->trigger();
  $titles=['maq_current'=>'Current air quality','maq_stations'=>'Monitoring-site AQI','maq_weather'=>'Meteorological data','maq_camera'=>'Visibility camera','maq_map'=>'Air quality station map'];
  $d=[];
  if(in_array($type,['maq_current','maq_stations','maq_map'],TRUE)){
   $f=$this->feed->get('aqi');$d['timing']=$f['timing'];$d['state']=$f['state'];$d['rows']=Data::stations($f['raw']);$d['current']=Data::highest($d['rows']);
  }
  if($type==='maq_current'){
   $d['style']=Data::style($config['display_style']??'bar');$intro=trim((string)($config['intro']??''));if($intro!=='')$d['intro']=$intro;$d['bands']=Data::bands();$p=Data::position($d['current']['aqi']??NULL);$d['position']=$p;
   if($p!==NULL){$a=deg2rad(180+$p*1.8);$d['needle']=['x'=>100+64*cos($a),'y'=>95+64*sin($a)];}
  }
  if($type==='maq_weather'){$f=$this->feed->get('weather');$d['timing']=$f['timing'];$d['state']=$f['state'];$d['metrics']=Data::weather($f['raw']);$d['source_time']=Data::sourceTime($f['raw']);}
  if($type==='maq_camera'){
   $d=Camera::defaults();
   $c=Settings::get('meck_aq_data_widgets.camera',[]);
   if(($c['approved']??FALSE)===TRUE && !empty($c['equivalent']) && !empty($c['equivalent_source']) && is_numeric($c['equivalent_valid_until']??NULL) && (int)$c['equivalent_valid_until']>time()){
    $d['equivalent']=(string)$c['equivalent'];$d['equivalent_source']=(string)$c['equivalent_source'];
   }
  }
  if($type!=='maq_camera')$d['refresh_key']=hash('sha256',$type.'|'.($config['_runtime_id']??Html::getUniqueId('aqw-instance')));
  if($type==='maq_map'){
   $reg=\Drupal::service('location_exchange.repository')->aq();
   $directory=StationDirectory::data($reg,$d['rows'],$config);
   if($d['state']==='stale')foreach($directory['locations'] as &$location){
    if($location['description']!=='Current readings unavailable'){
     $prefix='Earlier reading. ';
     $location['description']=$prefix.$location['description'];$location['map_summary']=$prefix.$location['map_summary'];
    }
   }
   unset($location);
   $snapshot=array_map(static fn(array $row):array=>['id'=>$row['id'],'description'=>$row['description'],'summary'=>$row['map_summary']??$row['description']],$directory['locations']);
   $map=\Drupal\property_map\DirectoryRenderer::build($directory,$config['_runtime_id']??Html::getUniqueId('aq-map'));
   $status=match($d['state']){'ok'=>'These are the current readings.','stale'=>'These are earlier readings. New ones are not available right now.','disabled'=>'Current readings unavailable.',default=>'Current readings unavailable.'};
   return ['#type'=>'container','#attributes'=>['class'=>['aqw-frame'],'data-aqw-key'=>$d['refresh_key'],'data-aqw-source'=>'aqi','data-aqw-map-readings'=>'','data-aqw-station-readings'=>json_encode($snapshot,JSON_INVALID_UTF8_SUBSTITUTE)],
    'map'=>$map,'meta'=>['#type'=>'container','#attributes'=>['data-aqw-map-meta'=>''],'timing'=>['#type'=>'inline_template','#template'=>"{% include '@meck_aq_data_widgets/readings-timing.html.twig' %}",'#context'=>['timing'=>$d['timing'],'compact'=>TRUE]],'status'=>['#type'=>'html_tag','#tag'=>'p','#value'=>$status.' The numbers match the stations in the list to the pins on the map. The pin colors do not show air quality.']],
    'controls'=>['#type'=>'inline_template','#template'=>"{% include '@meck_aq_data_widgets/readings-controls.html.twig' %}"],
    '#attached'=>['library'=>['meck_aq_data_widgets/widgets','meck_aq_data_widgets/readings','meck_component_base/heading']],
    '#cache'=>['max-age'=>0,'tags'=>['meck_aq_data_widgets','location_exchange']]];
  }
  $level=max(2,min(6,(int)($config['heading_level']??2)));
  // Shared heading style, highlight and alignment classes.
  $classes=\Drupal\meck_component_base\Heading::props(['heading_none'=>FALSE,'heading'=>'x']+$config)['classes'];
  return ['#theme'=>'meck_aq_data_widgets','#type'=>$type,'#title'=>($type==='maq_current'&&($d['state']??'')==='stale')?'Previously retrieved air quality':(trim($config['heading']??'')?:($titles[$type]??'Air quality')),'#tag'=>'h'.$level,'#child'=>'h'.min(6,$level+1),'#classes'=>$classes,'#id'=>Html::getUniqueId('aqw'),'#data'=>$d,'#attached'=>['library'=>['meck_aq_data_widgets/widgets','meck_aq_data_widgets/readings','meck_component_base/heading']],'#cache'=>['max-age'=>0,'tags'=>['meck_aq_data_widgets']]];
 }
}
