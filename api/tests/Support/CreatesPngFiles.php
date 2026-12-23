<?php

namespace Tests\Support;

trait CreatesPngFiles
{
    private function pngImage(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data))
            .$type
            .$data
            .pack('H*', hash('crc32b', $type.$data));

        $pixels = str_repeat("\0".str_repeat("\x40\x80\x60", $width), $height);
        $header = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', $header)
            .$chunk('IDAT', gzcompress($pixels))
            .$chunk('IEND', '');
    }
}
