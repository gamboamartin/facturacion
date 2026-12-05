<?php namespace gamboamartin\notificaciones\models; function date(string $format, ?int $timestamp=null):string{return \date($format,$timestamp??(int)(getenv('QA_MAIL_TIMESTAMP')?:1796400000));}
