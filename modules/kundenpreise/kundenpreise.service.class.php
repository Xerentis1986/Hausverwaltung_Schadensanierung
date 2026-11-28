<?php
declare(strict_types=1);
class KundenpreiseService {
    private static function ready(string $t):bool{return db()->tableExists($t);}
    public static function listLists():array{if(!self::ready('cpl_lists'))return [];return db()->fetchAll('SELECT l.*,c.company_name,c.first_name,c.last_name,COUNT(i.id) item_count FROM cpl_lists l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN cpl_items i ON i.list_id=l.id GROUP BY l.id ORDER BY l.id DESC');}
    public static function getList(int $id):?array{if($id<1||!self::ready('cpl_lists'))return null;return db()->fetchOne('SELECT * FROM cpl_lists WHERE id=?',[$id])?:null;}
    public static function getItems(int $id):array{if($id<1||!self::ready('cpl_items'))return [];return db()->fetchAll('SELECT i.*,a.article_number,a.name FROM cpl_items i JOIN articles a ON a.id=i.article_id WHERE i.list_id=? ORDER BY i.article_id,i.min_qty DESC',[$id]);}
    public static function saveList(array $d,int $user):array{if(!self::ready('cpl_lists'))return ['success'=>false,'message'=>'Preislisten-Tabellen sind noch nicht installiert.'];$id=(int)($d['id']??0);if(!$id&&self::isTrialLimited())return ['success'=>false,'message'=>'Im Testzeitraum sind maximal 5 Preislisten möglich.'];$name=trim((string)($d['name']??''));if($name==='')return ['success'=>false,'message'=>'Bitte eine Bezeichnung angeben.'];$row=['name'=>$name,'customer_id'=>(int)($d['customer_id']??0)?:null,'customer_group'=>trim((string)($d['customer_group']??''))?:null,'valid_from'=>trim((string)($d['valid_from']??''))?:null,'valid_to'=>trim((string)($d['valid_to']??''))?:null,'is_active'=>!empty($d['is_active'])?1:0,'notes'=>trim((string)($d['notes']??''))?:null];if($id)db()->update('cpl_lists',$row,'id=?',[$id]);else{$row['created_by']=$user?:null;$id=(int)db()->insert('cpl_lists',$row);}return ['success'=>true,'id'=>$id,'message'=>'Preisliste gespeichert.'];}
    public static function saveItems(int $id,array $items):array{if(!self::ready('cpl_lists')||!self::ready('cpl_items'))return ['success'=>false,'message'=>'Preislisten-Tabellen sind noch nicht installiert.'];if(!self::getList($id))return ['success'=>false,'message'=>'Preisliste nicht gefunden.'];db()->beginTransaction();try{db()->query('DELETE FROM cpl_items WHERE list_id=?',[$id]);foreach($items as$r){$a=(int)($r['article_id']??0);$price=(float)($r['price']??0);if($a>0&&$price>=0)db()->insert('cpl_items',['list_id'=>$id,'article_id'=>$a,'price'=>$price,'min_qty'=>max(1,(float)($r['min_qty']??1)),'notes'=>trim((string)($r['notes']??''))?:null]);}db()->commit();return ['success'=>true,'message'=>'Preisstaffeln gespeichert.'];}catch(Throwable $e){if(db()->inTransaction())db()->rollback();return ['success'=>false,'message'=>'Speichern fehlgeschlagen.'];}}
    public static function resolvePrice(int $customer,int $article,float $qty):?array{
        if(!self::ready('cpl_lists')||!self::ready('cpl_items'))return null;
        $today=date('Y-m-d');
        // 1) kundenspezifische Liste, 2) allgemeine Liste (customer_id NULL)
        $row=db()->fetchOne(
            "SELECT i.*, l.name AS list_name
             FROM cpl_lists l
             JOIN cpl_items i ON i.list_id = l.id
             WHERE l.is_active = 1
               AND i.article_id = ?
               AND (l.customer_id = ? OR l.customer_id IS NULL)
               AND (l.valid_from IS NULL OR l.valid_from <= ?)
               AND (l.valid_to IS NULL OR l.valid_to >= ?)
               AND i.min_qty <= ?
             ORDER BY (l.customer_id IS NULL) ASC, i.min_qty DESC
             LIMIT 1",
            [$article, $customer, $today, $today, $qty]
        );
        return $row ?: null;
    }
    public static function isTrialLimited():bool{if(!self::ready('cpl_lists'))return false;$s=class_exists('License')?License::getModuleTrialStatus('kundenpreise'):[];return($s['state']??'')==='active'&&(int)(db()->fetchOne('SELECT COUNT(*) c FROM cpl_lists')['c']??0)>=5;}
}
