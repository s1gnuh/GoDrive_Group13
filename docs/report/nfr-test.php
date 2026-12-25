<?php
// Đo và thử các yêu cầu phi chức năng cho mục 5.3 của báo cáo. CHỈ chạy trên máy cá nhân, với bản sao dữ liệu.
//   mysqladmin -u root create godrive_nfr && mysqldump -u root godrive | mysql -u root godrive_nfr
//   GODRIVE_DB_NAME=godrive_nfr GODRIVE_JWT_SECRET=nfr-secret-nfr-secret-nfr-secret-nfr-secret- \
//     PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8090 router.php        (Linux/macOS; Windows không chạy được nhiều worker)
//   php docs/report/nfr-test.php
// Cần MariaDB (dùng bảng seq_1_to_N). Script thêm khách, xe và đơn giả vào godrive_nfr.
if (PHP_SAPI !== "cli") exit;
date_default_timezone_set("Asia/Ho_Chi_Minh"); const B="http://127.0.0.1:8090"; $SEC=str_repeat("nfr-secret-",4);
$p=new PDO("mysql:host=127.0.0.1;dbname=godrive_nfr;charset=utf8mb4","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$D=fn($n)=>date("Y-m-d",strtotime(sprintf("%+d days",$n)));
function h($m,$u,$b=null,$t=null){$c=curl_init(B.$u);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_CUSTOMREQUEST=>$m,CURLOPT_HTTPHEADER=>array_filter(["Content-Type: application/json",$t?"Authorization: Bearer $t":null])]+($b!==null?[CURLOPT_POSTFIELDS=>json_encode($b)]:[]));return $c;}
function r($c){$x=curl_exec($c);return [curl_getinfo($c,CURLINFO_RESPONSE_CODE),$x,curl_getinfo($c,CURLINFO_TOTAL_TIME)*1000];}
$stat=function($a){sort($a);$n=count($a);return sprintf("n=%d median %.1f p95 %.1f max %.1f ms",$n,$a[intdiv($n,2)],$a[(int)($n*.95)],$a[$n-1]);};
$search=function($n) use($D){$a=[];for($i=0;$i<$n;$i++){[$c,$x,$t]=r(h("GET","/api/products.php?startDate=".$D(1+$i%60)."&endDate=".$D(4+$i%60)));if($c!=200)die("search $c $x");$a[]=$t;}return $a;};
$search(10); echo "SEARCH 50 cars / ",$p->query("select count(*) from bookings")->fetchColumn()," bookings: ",$stat($search(200)),"\n";
$adm=json_decode(r(h("POST","/api/login.php",["username"=>"admin","password"=>"admin123"]))[1],true)["token"];
// tokens
$hash=password_hash("matkhau123",PASSWORD_BCRYPT);$tok=[];$b64=fn($s)=>rtrim(strtr(base64_encode($s),"+/","-_"),"=");
for($i=0;$i<8;$i++){$e="load$i@example.com";$p->prepare("INSERT INTO customers(name,email,phone,joined_at,password_hash) VALUES('Khách Thử',?, '0987654321',CURDATE(),?)")->execute([$e,$hash]);$id=$p->lastInsertId();$b=$b64(json_encode(["id"=>(int)$id,"email"=>$e,"role"=>"customer","pwd"=>substr(hash("sha256",$hash),0,16),"exp"=>time()+3600]));$tok[]=$b.".".$b64(hash_hmac("sha256",$b,$SEC,true));}
$body=fn($s,$e)=>["customerName"=>"Nguyễn Văn Kiểm","customerPhone"=>"0987654321","carId"=>1,"startDate"=>$D($s),"endDate"=>$D($e),"paymentMethod"=>"Chuyển khoản","deliveryAddress"=>["city"=>"Hà Nội","detail"=>"Số 12","district"=>"Quận Hoàn Kiếm","ward"=>"Phường Hàng Bài","street"=>"Hàng Bài"]];
$won=[];$msgs=[];
for($k=0;$k<20;$k++){$p->exec("DELETE FROM bookings WHERE customer_email LIKE 'load%'");$mh=curl_multi_init();$cs=[];foreach($tok as $t){$c=h("POST","/api/orders.php",$body(100+$k*5,103+$k*5),$t);curl_multi_add_handle($mh,$c);$cs[]=$c;}
 do{curl_multi_exec($mh,$run);curl_multi_select($mh,.05);}while($run);$ok=0;foreach($cs as $c){$code=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$ok+=$code==200;@$msgs[$code.' '.($code==200?'':json_decode(curl_multi_getcontent($c),true)["error"]??'?')]++;}
 $won[]=$ok."/".$p->query("SELECT count(*) FROM bookings WHERE customer_email LIKE 'load%'")->fetchColumn();}
echo "CONC accepted/rows: ",json_encode(array_count_values($won)),' ',json_encode($msgs,JSON_UNESCAPED_UNICODE),"\n";
// fault injection
$fp=fn()=>md5(json_encode([$p->query("select * from bookings order by id")->fetchAll(),$p->query("select * from payments order by id")->fetchAll(),$p->query("select * from customers order by id")->fetchAll(),$p->query("select * from cars order by id")->fetchAll()]));
$bid=$p->query("SELECT id FROM bookings WHERE status='pending' AND payment_method IS NOT NULL AND customer_email NOT LIKE 'load%' LIMIT 1")->fetchColumn();
$p->exec("CREATE TRIGGER t1 BEFORE UPDATE ON customers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='simulated failure'");
$f=$fp();[$c,$x]=r(h("PATCH","/api/orders.php?id=$bid",["status"=>"confirmed"],$adm));echo "FAULT approve (customers): $c $x unchanged=",var_export($fp()===$f,1),"\n";
[$c,$x]=r(h("POST","/api/orders.php",$body(300,302),$tok[0]));echo "FAULT booking (customers): $c $x unchanged=",var_export($fp()===$f,1),"\n";
$p->exec("DROP TRIGGER t1");
[$c,$x]=r(h("PATCH","/api/orders.php?id=$bid",["status"=>"confirmed"],$adm));echo "after removing the trigger: $c changed=",var_export($fp()!==$f,1)," payments ",$p->query("select count(*) from payments where booking_id=$bid")->fetchColumn(),"\n";
$bid2=$bid; $p->exec("CREATE TRIGGER t2 BEFORE DELETE ON payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='simulated failure'");
$f=$fp();[$c,$x]=r(h("PATCH","/api/orders.php?id=$bid2",["status"=>"cancelled"],$adm));echo "FAULT cancel (payments): $c $x unchanged=",var_export($fp()===$f,1),"\n";$p->exec("DROP TRIGGER t2");
// authorization
$ep=[["GET","/api/orders.php"],["PATCH","/api/orders.php?id=$bid"],["PATCH","/api/orders.php?action=mark-rented&id=$bid"],["PATCH","/api/orders.php?action=mark-returned&id=$bid"],["POST","/api/products.php"],["PUT","/api/products.php?id=1"],["PATCH","/api/products.php?action=status&id=1"],["DELETE","/api/products.php?id=1"],["GET","/api/users.php"],["GET","/api/users.php?action=payments"],["PATCH","/api/users.php?action=payments&id=1"],["GET","/api/users.php?action=maintenance"],["POST","/api/users.php?action=maintenance"],["PATCH","/api/users.php?action=maintenance&id=1"],["DELETE","/api/users.php?action=maintenance&id=1"],["POST","/api/users.php?action=reset-password&id=1"],["GET","/api/login.php?action=admins"],["POST","/api/login.php?action=admins"],["DELETE","/api/login.php?action=admins&id=1"],["GET","/api/login.php?action=me"],["POST","/api/login.php?action=change-password"]];
$f=$fp();foreach($ep as [$m,$u]){$o=[];foreach([null,$tok[1]] as $t)$o[]=r(h($m,$u,$m=="GET"?null:["x"=>1],$t))[0];echo "AUTH $m ".preg_replace('/id=\d+/','id=N',$u)." none=$o[0] customer=$o[1]\n";}
foreach([["GET","/api/orders.php?action=lookup"],["GET","/api/auth.php?action=me"],["POST","/api/orders.php"]] as [$m,$u])echo "AUTH cust $m $u none=",r(h($m,$u,$m=="GET"?null:[]))[0]," admin=",r(h($m,$u,$m=="GET"?null:[],$adm))[0],"\n";
echo "auth unchanged=",var_export($fp()===$f,1),"\n";
// brute force
$o=[];for($i=0;$i<6;$i++)$o[]=r(h("POST","/api/auth.php?action=login",["email"=>"load3@example.com","password"=>"wrong$i"]))[0];$o[]="right:".r(h("POST","/api/auth.php?action=login",["email"=>"load3@example.com","password"=>"matkhau123"]))[0];echo "LOCK ",join(" ",$o),"\n";
echo "HASH ",json_encode($p->query("select left(password_hash,7) h,count(*) n,max(length(password_hash)) l from (select password_hash from admins union all select password_hash from customers where password_hash is not null) t group by h")->fetchAll(PDO::FETCH_ASSOC)),"\n";
// scale
$p->exec("DELETE FROM bookings WHERE customer_email LIKE 'load%'");
$p->exec("INSERT INTO cars(name,brand,type,seats,price,location,color) SELECT CONCAT(c.name,' ',s.seq),brand,type,seats,price,location,color FROM cars c JOIN seq_1_to_9 s");
$p->exec("INSERT INTO bookings(customer_name,customer_email,customer_phone,car_id,car_name,start_date,end_date,location,total,status,payment_method) SELECT 'Khách Thử','load0@example.com','0987654321',c.id,c.name,CURDATE()+INTERVAL (s.seq*7) DAY,CURDATE()+INTERVAL (s.seq*7+3) DAY,location,price*3,'confirmed','Tiền mặt' FROM cars c JOIN seq_1_to_10 s");
echo "SEARCH ",$p->query("select count(*) from cars")->fetchColumn()," cars / ",$p->query("select count(*) from bookings")->fetchColumn()," bookings: ",$stat($search(200)),"\n";
