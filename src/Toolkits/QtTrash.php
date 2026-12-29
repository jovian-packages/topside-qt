<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use QFile;
use Surface\Contracts\Toolkits\Trash;

/**
 * The user's trash, as Qt finds it. What it takes can be put back from the file manager. A disk with no trash
 * of its own, such as some network ones, refuses, and Qt says so.
 */
class QtTrash implements Trash
{
    public function available(): bool
    {
        return true;
    }

    public function put(string $path): ?string
    {
        $file = new QFile($path);

        return $file->moveToTrash() ? null : $file->errorString();
    }
}
