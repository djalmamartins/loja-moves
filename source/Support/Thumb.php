<?php

namespace Source\Support;
use MovesCode\Cropper\Cropper;

/**
 * ERP | Class Thumb
 *
 * @author Djalma Martins
 * @package Source\Support
 */
class Thumb
{
    /** @var Cropper */
    private $cropper;

    /** @var string */
    private $uploads;

    /**
     * Thumb constructor.
     */
    public function __construct()
    {
        $this->cropper = new Cropper(CONF_IMAGE_CACHE, CONF_IMAGE_QUALITY['jpg'], CONF_IMAGE_QUALITY['png']);
        $this->uploads = CONF_UPLOAD_DIR;
    }

    /**
     * @param string $image
     * @param int $width
     * @param int|null $height
     * @return string|null nulo quando o arquivo não existe ou não é uma imagem válida
     */
    public function make(string $image, int $width, ?int $height = null): ?string
    {
        try {
            return $this->cropper->make("{$this->uploads}/{$image}", $width, $height);
        } catch (\RuntimeException $exception) {
            // Uma foto corrompida não pode derrubar a página inteira.
            AppLogger::log('warning', $exception->getMessage(), ['image' => $image], 'media');
            return null;
        }
    }

    /**
     * @param string|null $image
     */
    public function flush(?string $image = null): void
    {
        if ($image) {
            $this->cropper->flush("{$this->uploads}/{$image}");
            return;
        }

        $this->cropper->flush();
        return;
    }

    /**
     * @return Cropper
     */
    public function cropper(): Cropper
    {
        return $this->cropper;
    }
}