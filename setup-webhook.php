<?php
declare(strict_types=1);
require __DIR__.'/src/bootstrap.php';
$url=rtrim(envv('APP_URL'),'/').'/webhook.php';$secret=envv('WEBHOOK_SECRET');
if(!filter_var($url,FILTER_VALIDATE_URL)||!str_starts_with($url,'https://')){fwrite(STDERR,"Set APP_URL to your public HTTPS URL in environment.\n");exit(1);}
$data=['url'=>$url,'allowed_updates'=>json_encode(['message'])];if($secret!=='')$data['secret_token']=$secret;
print_r(tg('setWebhook',$data));
