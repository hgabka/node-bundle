<?php

namespace Hgabka\NodeBundle\Demo;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\MediaBundle\Entity\Folder;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\MediaBundle\Helper\MediaManager;
use Hgabka\MediaBundle\Helper\Services\MediaCreatorService;
use Hgabka\MediaBundle\Repository\FolderRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Throwable;

use function count;
use function function_exists;

/**
 * The images of the demo content: simple pictures made here (no download), kept in a media folder of their own, so a
 * run reuses what is there and the full clean removes them (the files too).
 */
readonly class DemoMedia
{
    public const string FOLDER = 'demo-media';

    public function __construct(
        private EntityManagerInterface $em,
        private MediaCreatorService $creator,
        private MediaManager $mediaManager,
        private HgabkaUtils $utils,
    ) {
    }

    /** the pictures are drawn with GD */
    public function isAvailable(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    /**
     * At least $count demo images (the ones in the folder already, then new ones).
     *
     * The colors of a new image do not come from the seeded random numbers of the run: the content of a run must be
     * the same whether the images were drawn by it or by an earlier run.
     *
     * @throws DemoException
     * @throws LogicException
     * @throws ORMException
     * @throws RandomException
     * @throws UniqueConstraintViolationException
     * @throws ServiceCircularReferenceException
     * @throws RuntimeException
     *
     * @return list<Media>
     */
    public function images(int $count): array
    {
        $folder = $this->folder();
        $media = array_values($this->existing($folder));

        for ($i = count($media); $i < $count; ++$i) {
            $media[] = $this->draw($i + 1, $folder);
        }

        return $media;
    }

    /** how many demo images there are (the ones marked deleted too: they are removed as well) */
    public function count(): int
    {
        $folder = $this->findFolder();

        return null === $folder ? 0 : count($this->em->getRepository(Media::class)->findBy(['folder' => $folder]));
    }

    /**
     * Removes the demo images for good: the files, the rows and the demo folder, which is ours (nothing else is made
     * there). Not "deleted" as the admin does, so nothing is left for the media:clean-deleted-media command, which
     * would clean the images of the whole site.
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return int the number of images removed
     */
    public function remove(): int
    {
        $folder = $this->findFolder();
        if (null === $folder) {
            return 0;
        }

        $removed = 0;
        foreach ($this->em->getRepository(Media::class)->findBy(['folder' => $folder]) as $media) {
            try {
                $this->mediaManager->removeMedia($media);
            } catch (Throwable) {
                // the file is gone already: the row still has to go
            }
            foreach ($media->getTranslations() as $translation) {
                $this->em->remove($translation);
            }
            $this->em->remove($media);
            ++$removed;
        }
        $this->em->flush();

        // the folder, unless somebody put something else into it
        /** @var FolderRepository $folders */
        $folders = $this->em->getRepository(Folder::class);
        if (0 === $this->em->getRepository(Media::class)->count(['folder' => $folder]) && 0 === $folders->count(['parent' => $folder])) {
            // the tree of the folders closes the gap by itself when a folder is removed
            foreach ($folder->getTranslations() as $translation) {
                $this->em->remove($translation);
            }
            $this->em->remove($folder);
            $this->em->flush();
        }

        return $removed;
    }

    /**
     * @return array<int, Media>
     */
    public function existing(Folder $folder): array
    {
        return $this->em->getRepository(Media::class)->findBy(['folder' => $folder, 'deleted' => false]);
    }

    private function findFolder(): ?Folder
    {
        $folder = $this->em->getRepository(Folder::class)->findOneBy(['internalName' => self::FOLDER]);

        return $folder instanceof Folder && !$folder->isDeleted() ? $folder : null;
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws RuntimeException
     */
    private function folder(): Folder
    {
        $folder = $this->findFolder();
        if (null !== $folder) {
            return $folder;
        }

        /** @var FolderRepository $repository */
        $repository = $this->em->getRepository(Folder::class);
        $parent = $repository->findOneBy(['internalName' => 'imageroot']) ?? $repository->getFirstTopFolder();

        $folder = new Folder();
        $folder
            ->setParent($parent)
            ->setInternalName(self::FOLDER)
            ->setCurrentLocale((string) $this->utils->getCurrentLocale())
            ->setName('Demo')
            ->setRel('image')
        ;
        $this->em->persist($folder);
        $this->em->flush();

        return $folder;
    }

    /**
     * @throws DemoException
     * @throws LogicException
     * @throws RandomException
     * @throws ORMException
     * @throws RuntimeException
     * @throws UniqueConstraintViolationException
     */
    private function draw(int $number, Folder $folder): Media
    {
        $image = imagecreatetruecolor(1200, 800);
        if (false === $image) {
            throw new DemoException('The demo image could not be drawn (GD).');
        }

        $channel = static fn (): int => max(0, min(255, random_int(40, 200)));
        $background = (int) imagecolorallocate($image, $channel(), $channel(), $channel());
        $light = (int) imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, 1199, 799, $background);
        imagefilledellipse($image, random_int(200, 1000), random_int(150, 650), 520, 520, (int) imagecolorallocatealpha($image, 255, 255, 255, 100));
        imagestring($image, 5, 560, 390, 'Demo ' . $number, $light);

        $directory = sys_get_temp_dir() . '/hg_demo_' . bin2hex(random_bytes(4));
        mkdir($directory);
        $path = $directory . '/demo-' . $number . '.png';
        imagepng($image, $path);

        try {
            return $this->creator->createFile($path, $folder);
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }
}
