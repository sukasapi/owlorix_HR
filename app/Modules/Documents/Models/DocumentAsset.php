<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Model;

/** An image uploaded for the document builder: background, signature, stamp, ornament. Private disk. */
class DocumentAsset extends Model
{
    public const DISK = 'local';

    protected $fillable = ['name', 'path', 'mime', 'width', 'height', 'uploaded_by'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    public function url(): string
    {
        return route('documents.assets.show', ['asset' => $this->id, 'v' => substr(md5($this->path), 0, 8)], absolute: false);
    }

    /** @return array{id: int, name: string, url: string, width: int, height: int} */
    public function toClient(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'url' => $this->url(), 'width' => $this->width, 'height' => $this->height];
    }
}
