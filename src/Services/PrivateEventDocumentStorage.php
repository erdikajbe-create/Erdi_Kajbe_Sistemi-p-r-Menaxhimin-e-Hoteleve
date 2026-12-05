<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\ValidationException;

final readonly class PrivateEventDocumentStorage
{
    private const MIME=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    private function directory(): string { return dirname(__DIR__,2).'/storage/private/event-documents'; }
    public function saveBytes(string $bytes): string
    {if($bytes===''||strlen($bytes)>12_000_000)throw new ValidationException(['document'=>'Dokumenti i krijuar është bosh ose tejkalon madhësinë e lejuar.']);$name=bin2hex(random_bytes(32));$dir=$this->directory();if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new ValidationException(['document'=>'Ruajtja private e dokumentit dështoi.']);if(file_put_contents($dir.'/'.$name.'.pdf',$bytes,LOCK_EX)===false)throw new ValidationException(['document'=>'Ruajtja private e dokumentit dështoi.']);return $name;}
    public function upload(?array $file): array
    {if(!$file||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??'')))throw new ValidationException(['document'=>'Zgjidh dokument të vlefshëm për ngarkim.']);$size=filesize($file['tmp_name']);$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);if($size===false||$size<1||$size>10_485_760||!isset(self::MIME[$mime])||($mime==='application/pdf'&&file_get_contents($file['tmp_name'],false,null,0,5)!=='%PDF-'))throw new ValidationException(['document'=>'Lejohen vetëm PDF, JPG, PNG ose WebP deri në 10 MB.']);if(str_starts_with($mime,'image/')&&@getimagesize($file['tmp_name'])===false)throw new ValidationException(['document'=>'Skedari i imazhit nuk është i vlefshëm.']);$original=basename(str_replace('\\','/',(string)($file['name']??'document')));$original=mb_substr(preg_replace('/[^\pL\pN._ -]/u','_', $original)??'document',0,180);$stored=bin2hex(random_bytes(32));$dir=$this->directory();if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new ValidationException(['document'=>'Dosja private nuk mund të krijohet.']);$ext=self::MIME[$mime];if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$stored.'.'.$ext))throw new ValidationException(['document'=>'Dokumenti nuk mund të ruhet.']);return ['stored'=>$stored,'extension'=>$ext,'original'=>$original,'mime'=>$mime,'size'=>(int)$size];}
    public function read(string $stored,string $extension): ?string {if(!preg_match('/^[a-f0-9]{64}$/',$stored)||!in_array($extension,['pdf','jpg','png','webp'],true))return null;$path=$this->directory().'/'.$stored.'.'.$extension;return is_file($path)?file_get_contents($path):null;}
}
