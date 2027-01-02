<?php
namespace Drupal\meck_aq_data_widgets;
/** Fixed source images and descriptions checked against the county references. */
final class Camera {
 public static function defaults():array{return [
 'ready'=>TRUE,
 'image'=>'https://mecksusftp001.blob.core.windows.net/airquality/visibility_images/current_visibility_image.jpg',
 'good_image'=>'https://mecknc.widen.net/content/wp53ujqwqm/web/Air-Monitoring-%20Good%20AQ%20Image',
 'landmark_image'=>'https://mecknc.widen.net/content/u6qhympw8w/web/Air-Monitoring-Landmarks%20Image',
 'viewpoint'=>'Camera view toward the Charlotte skyline.',
 'good_alt'=>'The Charlotte skyline on a clear day, beyond trees and low office buildings',
 'landmark_alt'=>'The Charlotte skyline with five landmarks labeled',
 'landmark_intro'=>'From left to right: Capital Towers (0.8 miles), Duke Energy Center (5.6 miles), Vue Building (6.1 miles), Bank of America Center (5.8 miles) and ABB Tower (17.2 miles).',
 ];}
}
