<?php
use Drupal\meck_aq_data_widgets\Geography;
use Drupal\meck_aq_data_widgets\Camera;
test('real station defaults and official identifiers',function(){
 $r=Geography::registry();eq(count($r),6);eq($r['Garinger']['aqs_id'],'37-119-0041');eq($r['I-85 Equipment Drive']['aqs_id'],'37-119-0050');
 foreach($r as $p)if(!$p['verified']||!is_numeric($p['lat'])||$p['lat']<35||$p['lat']>36)throw new Exception('unverified/invalid');
});
test('real reference geography and fixed projected points',function(){
 $g=Geography::map(Geography::registry());eq(count($g['points']),6);if(strlen($g['boundary'])<100)throw new Exception('no real geography');
 foreach($g['points'] as $p)if($p['x']<0||$p['x']>600||$p['y']<0||$p['y']>360)throw new Exception('point outside extent');
});
test('camera defaults functional, contextual not fabricated live conditions',function(){
 $c=Camera::defaults();eq($c['ready'],true);eq(str_contains($c['image'],'current_visibility_image.jpg'),true);
 if(!str_contains($c['landmark_intro'],'17.2'))throw new Exception('missing description');
});
test('unmatched station reading retained but never assigned guessed coordinates',function(){
 $rows=\Drupal\meck_aq_data_widgets\Data::stations(['rows'=>[['row'=>['site'=>'Unknown new monitor','parameter'=>'PM2.5','aqi'=>'0']]]]);
 eq(count($rows),1);eq($rows[0]['aqi'],0);eq(isset(Geography::registry()[$rows[0]['id']]),false);
});
test('camera assets stay on fixed public hosts and expose no keyed URL',function(){
 foreach(['image','good_image','landmark_image'] as $key){$u=Camera::defaults()[$key];eq(parse_url($u,PHP_URL_SCHEME),'https');eq(parse_url($u,PHP_URL_QUERY),null);if(!in_array(parse_url($u,PHP_URL_HOST),['mecknc.widen.net','mecksusftp001.blob.core.windows.net']))throw new Exception('unapproved host');}
});
