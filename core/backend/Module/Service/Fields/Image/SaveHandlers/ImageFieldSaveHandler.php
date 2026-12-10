<?php
/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2025 SuiteCRM Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUITECRM, SUITECRM DISCLAIMS THE
 * WARRANTY OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License
 * version 3, these Appropriate Legal Notices must retain the display of the
 * "Supercharged by SuiteCRM" logo. If the display of the logos is not reasonably
 * feasible for technical reasons, the Appropriate Legal Notices must display
 * the words "Supercharged by SuiteCRM".
 */

namespace App\Module\Service\Fields\Image\SaveHandlers;

use App\Data\Entity\Record;
use App\Data\Service\Record\RecordSaveHandlers\RecordFieldTypeSaveHandlerInterface;
use App\FieldDefinitions\Entity\FieldDefinition;
use App\MediaObjects\Repository\MediaObjectManagerInterface;
use App\MediaObjects\Security\MediaObjectVoter;
use App\Module\Service\ModuleNameMapperInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;


#[Autoconfigure(lazy: true)]
class ImageFieldSaveHandler implements RecordFieldTypeSaveHandlerInterface
{
    public function __construct(
        protected MediaObjectManagerInterface $mediaObjectManager,
        protected ModuleNameMapperInterface $moduleNameMapper,
        protected LoggerInterface $logger,
        protected AuthorizationCheckerInterface $authorizationChecker
    ) {
    }


    public function getModule(): string
    {
        return 'default';
    }

    public function getFieldType(): string
    {
        return 'image';
    }

    public function getKey(): string
    {
        return 'default';
    }

    public function getModes(): array
    {
        return ['after-save'];
    }

    public function getOrder(): int
    {
        return 0;
    }

    public function getHandlerKey(): string
    {
        return $this->getKey();
    }


    public function run(?Record $previousVersion, Record $inputRecord, ?Record $savedRecord, FieldDefinition $fieldDefinition, string $field): void
    {
        if ($savedRecord === null) {
            return;
        }

        $vardef = $fieldDefinition->getVardef();
        $fieldVardef = $vardef[$field];

        if (empty($fieldVardef)) {
            return;
        }

        $storageType = $fieldVardef['metadata']['storage_type'] ?? '';
        if (empty($storageType)) {
            return;
        }

        $attributes = $inputRecord->getAttributes();

        if (!isset($attributes[$field])) {
            return;
        }

        $fileFieldData = $attributes[$field] ?? [];
        $mediaObjectId = $fileFieldData['id'] ?? '';

        $parentType = $this->moduleNameMapper->toLegacy($savedRecord->getModule());
        $parentId = $savedRecord->getId();

        $currentMediaObjects = $this->mediaObjectManager->getLinkedMediaObjects($storageType, $parentType, $parentId, $field) ?? [];

        if (empty($mediaObjectId)) {
            foreach ($currentMediaObjects as $currentMediaObject) {
                // This will delete the media object from the repository and file system
                $this->mediaObjectManager->deleteMediaObject($storageType, $currentMediaObject);
                $this->mediaObjectManager->deleteCompressedMediaObject($storageType, $currentMediaObject);
            }

            $legacyMediaObjects = $this->mediaObjectManager->getLinkedMediaObjects('legacy-images', $parentType, $parentId, $field) ?? [];
            foreach ($legacyMediaObjects as $legacyMediaObject) {
                // This will delete the media object from the repository and file system
                $this->mediaObjectManager->deleteMediaObject('legacy-images', $legacyMediaObject);
            }

            return;
        }

        $mediaObject = $this->mediaObjectManager->getMediaObject($storageType, $mediaObjectId);

        if (!$mediaObject) {
            return;
        }

        $isLinked = in_array($mediaObject->getId(), array_map(static fn($linked) => $linked->getId(), $currentMediaObjects), true);
        if (!$isLinked && !$this->authorizationChecker->isGranted(MediaObjectVoter::LINK, $mediaObject)) {
            return;
        }

        $mediaObject->setParentType($parentType);
        $mediaObject->setParentId($parentId);
        $mediaObject->setParentField($field);
        $mediaObject->setTemporary(false);

        foreach ($currentMediaObjects as $currentMediaObject) {
            if ($currentMediaObject->getId() !== $mediaObject->getId()) {
                // This will delete the media object from the repository and file system
                $this->mediaObjectManager->deleteMediaObject($storageType, $currentMediaObject);
                $this->mediaObjectManager->deleteCompressedMediaObject($storageType, $currentMediaObject);
            }
        }

        $legacyMediaObjects = $this->mediaObjectManager->getLinkedMediaObjects('legacy-images', $parentType, $parentId, $field) ?? [];
        foreach ($legacyMediaObjects as $legacyMediaObject) {
            if ($legacyMediaObject->getId() !== $mediaObject->getId()) {
                // This will delete the media object from the repository and file system
                $this->mediaObjectManager->deleteMediaObject('legacy-images', $legacyMediaObject);
            }
        }

        $this->mediaObjectManager->saveMediaObject($storageType, $mediaObject);

        $compressedMediaObject = $this->mediaObjectManager->getCompressedMediaObject($storageType, $mediaObject);

        if ($compressedMediaObject !== null || isFalse($fieldVardef['metadata']['createThumbnail'] ?? true)) {
            return;
        }

        $options = [
            'width' => $fieldVardef['metadata']['thumbnailWidth'] ?? 0,
            'height' => $fieldVardef['metadata']['thumbnailHeight'] ?? 0
        ];

        $newCompressedMediaObject = $this->mediaObjectManager->createCompressedMediaObject($storageType, $mediaObject, $options);

        if ($newCompressedMediaObject === null) {
            $this->logger->error('Failed to create compressed media object for media object ID: ' . $mediaObject->getId());
        }
    }

}
