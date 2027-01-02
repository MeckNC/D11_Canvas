<?php
// Jan. 1, 2027: plain words; the landmarks are named in one sentence.
test('camera: landmarks described in plain words, controls intact',function(){
 $c=\Drupal\meck_aq_data_widgets\Camera::defaults();
 $h=aqw_render(['type'=>'maq_camera','id'=>'aqw-9','tag'=>'h2','child'=>'h3','title'=>'Visibility camera','data'=>$c]);
 foreach(['aria-describedby="aqw-9-landmarks"','id="aqw-9-landmarks"',$c['landmark_intro'],$c['good_alt'],'data-camera-image','data-camera-fallback','data-camera-refresh'] as $k)if(!str_contains($h,$k))throw new Exception("lost $k");
 foreach(['long description','timezone','overlay'] as $k)if(str_contains($h,$k))throw new Exception("still says $k");
});
