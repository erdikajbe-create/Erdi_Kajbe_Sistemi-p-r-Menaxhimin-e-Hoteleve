<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\ValidationException;

final readonly class EventSpaceImageStorage
{
    private const TYPES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];

    public function store(?array $file): ?string
    {
        if($file===null||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
        if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new ValidationException(['image'=>'Ngarkimi i fotografisë dështoi.']);
        $size=filesize($file['tmp_name']);$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$info=@getimagesize($file['tmp_name']);
        if($size===false||$size<1||$size>5_242_880||!isset(self::TYPES[$mime])||$info===false||$info[0]<1||$info[1]<1||$info[0]>5000||$info[1]>5000)throw new ValidationException(['image'=>'Përdor JPG, PNG ose WebP deri në 5 MB dhe 5000×5000 pikselë.']);
        $dir=dirname(__DIR__,2).'/public/uploads/event-spaces';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new ValidationException(['image'=>'Dosja e fotografive nuk mund të krijohet.']);
        $filename=bin2hex(random_bytes(16)).'.'.self::TYPES[$mime];if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$filename))throw new ValidationException(['image'=>'Fotografia nuk mund të ruhet.']);
        return 'uploads/event-spaces/'.$filename;
    }

    public function validPath(string $path): bool{return preg_match('~^uploads/event-spaces/[a-f0-9]{32}\.(?:jpg|png|webp)$~',$path)===1;}
}
