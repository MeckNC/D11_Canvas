<?php

/**
 * @file
 * Lists small things to look at on a site's imported pages.
 *
 * Repeated or empty headings, weak alt text, videos with the same caption,
 * dates and times that are not AP style, bare addresses and "here" links.
 *
 * Use: S=aq drush php:script look --script-path=MODULE/scripts
 */

use Drupal\node\Entity\Node;
$site=getenv('S')?:'aq';
$o='';
\Drupal::service('account_switcher')->switchTo(new \Drupal\Core\Session\AnonymousUserSession());
foreach(\Drupal::database()->query("SELECT old_nid,nid FROM {meck_site_import} WHERE site=:s AND nid>0 ORDER BY old_nid",[':s'=>$site])->fetchAllKeyed() as $old=>$nid){
 $n=Node::load($nid); if(!$n||!$n->isPublished())continue;
 try{$b=\Drupal::entityTypeManager()->getViewBuilder('node')->view($n,'full');$h=(string)\Drupal::service('renderer')->renderInIsolation($b);}catch(\Throwable $e){$o.="$old FAIL ".$e->getMessage()."\n";continue;}
 $d=new DOMDocument();@$d->loadHTML('<?xml encoding="utf-8"?>'.$h);$x=new DOMXPath($d);
 foreach($x->query('//script|//style|//template') as $s)$s->parentNode->removeChild($s);
 $f=[];$t=fn($e)=>trim(preg_replace('/\s+/u',' ',$e->textContent));
 $seen=[];foreach($x->query('//h1|//h2|//h3|//h4') as $e){$v=$t($e);if($v===''){$f[]="EMPTY ".$e->nodeName;continue;}if($e->nodeName!='h1'&&mb_strtolower($v)==mb_strtolower($n->label()))$f[]="SAME-AS-TITLE ".$e->nodeName;if(isset($seen[$v])&&$e->nodeName!='h1')$f[]="TWICE: $v";$seen[$v]=1;if(mb_strlen($v)>90)$f[]="LONG HEADING: ".mb_substr($v,0,60);if(mb_strlen($v)>8&&$v===mb_strtoupper($v))$f[]="CAPS: $v";}
 foreach($x->query('//img') as $e){$a=$e->getAttribute('alt');if(!$e->hasAttribute('alt')||(mb_strlen($a)<12&&$a!=='')||preg_match('/\.(jpe?g|png)|_|^(image|photo|picture|sticker|logo)\b/i',$a))$f[]="ALT[$a] ".basename(strtok($e->getAttribute('src'),'?'));}
 $c=[];foreach($x->query('//*[contains(@class,"caption")]') as $e){$v=$t($e);if($v!==''&&isset($c[$v]))$f[]="SAME CAPTION: $v";$c[$v]=1;}
 $all=$t($d->documentElement);
 if(preg_match_all('~.{0,18}\b\d{1,2}/\d{1,2}/\d{2,4}\b~u',$all,$m))$f[]='DATES '.count($m[0]).': '.$m[0][0];
 if(preg_match_all('~\b(?:January|February|August|September|October|November|December) \d{1,2}(?:st|nd|rd|th)?\b|\b\d{1,2}(?::00)? ?(?:AM|PM|am|pm)\b|\b\d{1,2}:00 ?[ap]\.?m~u',$all,$m))$f[]='AP '.count($m[0]).': '.implode(', ',array_slice(array_unique($m[0]),0,3));
 if(preg_match_all('~https?://\S{20,}~',$all,$m))$f[]='RAW URL: '.mb_substr($m[0][0],0,50);
 foreach($x->query('//a') as $e){$v=mb_strtolower($t($e));if(in_array($v,['here','click here','read more','learn more','more','link'],true))$f[]="LINK '$v'";}
 if(mb_strlen($all)<200)$f[]="SHORT ".mb_strlen($all);
 if($f)$o.="$old ".mb_substr($n->label(),0,30).": ".implode('; ',array_unique($f))."\n";
}
echo $o;
