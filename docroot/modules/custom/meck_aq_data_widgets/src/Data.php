<?php

declare(strict_types=1);
namespace Drupal\meck_aq_data_widgets;

/** Validated public-feed data; never HTML or invented observations. */
final class Data {
  public static function position(?int $aqi):?float {return $aqi===NULL?NULL:min(500,max(0,$aqi))/5.0;}
  public static function bands():array {
    $bounds=[0,50,100,150,200,300,500];$out=[];
    for($i=0;$i<6;$i++) {
      $start=$bounds[$i]/5.0;$end=$bounds[$i+1]/5.0;
      $a=deg2rad(180+$start*1.8);$b=deg2rad(180+$end*1.8);
      $out[]=['category'=>$i+1,'start'=>$start,'end'=>$end,'width'=>$end-$start,'path'=>sprintf('M %.3f %.3f A 80 80 0 0 1 %.3f %.3f',100+80*cos($a),95+80*sin($a),100+80*cos($b),95+80*sin($b))];
    } return $out;
  }
  public static function style(mixed $s): string { return $s === 'dial' ? 'dial' : 'bar'; }
  public static function stations(mixed $data): array {
    $out=[];
    if (!is_array($data) || !is_array($data['rows'] ?? NULL)) return [];
    foreach($data['rows'] as $wrap) {
      $r=is_array($wrap) ? ($wrap['row'] ?? NULL) : NULL;
      if(!is_array($r) || !is_string($r['site'] ?? NULL) || !is_string($r['parameter'] ?? NULL)) continue;
      $aqi=Aqi::parseAqi($r['aqi'] ?? NULL);
      $p=strtoupper(trim($r['parameter']));
      if(!in_array($p,['OZONE','O3','PM2.5','PM10','NO2','SO2','CO'],TRUE)) continue;
      $cat=$aqi === NULL ? NULL : Aqi::categoryForAqi($aqi);
      // Keep unavailable instruments; do not turn a sentinel into Good.
      $out[]=['id'=>trim($r['site']), 'site'=>trim($r['site']), 'pollutant'=>in_array($p,['OZONE','O3'])?'Ozone':$p, 'aqi'=>$aqi, 'category'=>$cat, 'label'=>$cat ? Aqi::label($cat):'Unavailable', 'observed'=>self::observed($r['date'] ?? NULL)];
    }
    return $out;
  }
  public static function highest(array $rows): ?array {
    $best=NULL;
    foreach($rows as $r) if(in_array($r['pollutant'],['Ozone','PM2.5'],TRUE) && $r['aqi']!==NULL && ($best===NULL || $r['aqi']>$best['aqi']))$best=$r;
    return $best;
  }
  public static function observed(mixed $s): ?string {
    if(!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D',$s))return NULL;
    try { $d=new \DateTimeImmutable($s); $e=\DateTimeImmutable::getLastErrors();if($e && ($e['warning_count']||$e['error_count']))return NULL;$d=$d->setTimezone(new \DateTimeZone('America/New_York')); }
    catch(\Exception){return NULL;}
    $m=['','Jan.','Feb.','March','April','May','June','July','Aug.','Sept.','Oct.','Nov.','Dec.'];
    return $m[(int)$d->format('n')].' '.$d->format('j, Y').' · '.$d->format('g:i').' '.($d->format('a')==='am'?'a.m.':'p.m.').' '.$d->format('T');
  }
  public static function sourceTime(mixed $data):?string {
    $times=[];
    foreach(is_array($data['rows']??NULL)?$data['rows']:[] as $wrap){
      $v=$wrap['row']['Date']??NULL;
      if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$v))return NULL;
      try{$d=new \DateTimeImmutable($v,new \DateTimeZone('UTC'));$e=\DateTimeImmutable::getLastErrors();if($e&&($e['warning_count']||$e['error_count']))return NULL;}catch(\Exception){return NULL;}
      $times[$v]=TRUE;
    }
    if(count($times)!==1)return NULL;
    // "Jan. 1, 8 p.m." The station's own clock, as supplied.
    return \Drupal\meck_component_base\ApDate::stamp(new \DateTimeImmutable((string)array_key_first($times),new \DateTimeZone('UTC')),'UTC');
  }
  public static function weather(mixed $data): array {
    $defs=['TEMPOF'=>['Temperature','°F',1],'BP'=>['Pressure','mmHg',0],'PREC'=>['Precipitation','mm',1],'RH'=>['Humidity','%',0],'WSVMPH'=>['Wind speed','mph',0],'WD'=>['Wind direction','degrees',0],'SRAD'=>['Solar radiation','W/m²',0]];
    $out=[];foreach($defs as [$label,$unit,$round])$out[$label]=['value'=>'Unavailable'];
    foreach(is_array($data['rows']??NULL)?$data['rows']:[] as $wrap){$r=$wrap['row']??[];$p=$r['ParameterName']??'';if(!isset($defs[$p]))continue;[$label,$unit,$round]=$defs[$p];
      if(!in_array($r['RawLoggerFlags']??NULL,['','>P','>f','f'],TRUE)){$out[$label]=['value'=>'Sensor disabled'];continue;}
      $v=$r['finalvalue']??NULL;if(!is_numeric($v)||!is_finite((float)$v)||(float)$v===-999.0)continue;
      $v=(float)$v;
      if(($p!=='TEMPOF'&&$v<0)||($p==='RH'&&$v>100)||($p==='WD'&&$v>360))continue;
      if($p==='WD'){$dirs=['N','NNE','NE','ENE','E','ESE','SE','SSE','S','SSW','SW','WSW','W','WNW','NW','NNW'];$value=$dirs[((int)round($v/22.5))%16].' ('.round($v).'°)';}
      else $value=round($v,$round).($unit==='%'?'%':' '.$unit);
      $out[$label]=['value'=>$value];
    }
    return $out;
  }
  public static function registry(mixed $rows): array {
    $out=[];if(!is_array($rows))return [];
    foreach($rows as $r){if(!is_array($r)||($r['verified']??FALSE)!==TRUE||!is_string($r['id']??NULL)||!is_numeric($r['lat']??NULL)||!is_numeric($r['lon']??NULL)||abs((float)$r['lat'])>90||abs((float)$r['lon'])>180||($r['datum']??'')!=='WGS84'||!is_string($r['source']??NULL)||!filter_var($r['source'],FILTER_VALIDATE_URL)||parse_url($r['source'],PHP_URL_SCHEME)!=='https')continue;
      $out[$r['id']]=['lat'=>(float)$r['lat'],'lon'=>(float)$r['lon'],'source'=>$r['source']];}
    return $out;
  }
}
