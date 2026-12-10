<?php
/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2026 SuiteCRM Ltd.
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

namespace App\MediaObjects\Security;

use App\Data\LegacyHandler\PreparedStatementHandler;
use App\Engine\LegacyHandler\AclHandler;
use App\MediaObjects\Entity\MediaObjectInterface;
use App\MediaObjects\Repository\MediaObjectManagerInterface;
use App\Module\Service\ModuleNameMapperInterface;
use App\Module\Users\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class MediaObjectVoter extends Voter
{
    public const VIEW = 'MEDIA_OBJECT_VIEW';

    // For a record save linking a file it isn't linked to yet. Only the saver's own temporary
    // uploads qualify: linking anything else would move another record's file onto this one.
    public const LINK = 'MEDIA_OBJECT_LINK';

    public function __construct(
        protected AclHandler $aclHandler,
        protected MediaObjectManagerInterface $mediaObjectManager,
        protected ModuleNameMapperInterface $moduleNameMapper,
        protected PreparedStatementHandler $preparedStatementHandler,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::LINK], true) && $subject instanceof MediaObjectInterface;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if ($attribute === self::LINK) {
            return !$subject->isDeleted() && $subject->getTemporary() && $this->isUploader($subject, $user);
        }

        return $this->canView($subject, $user);
    }

    // Temporary uploads belong to no record yet, but the uploader's form previews them, so the
    // uploader keeps access until the record save links them. Thumbnails (parent type MediaObject)
    // follow the image they were made from.
    protected function canView(MediaObjectInterface $mediaObject, mixed $user, bool $isThumbnail = false): bool
    {
        if ($mediaObject->isDeleted()) {
            return false;
        }

        if ($mediaObject->getTemporary()) {
            return $this->isUploader($mediaObject, $user);
        }

        $parentType = $mediaObject->getParentType();
        $parentId = $mediaObject->getParentId();

        if (empty($parentType) || empty($parentId)) {
            return false;
        }

        if ($parentType === 'MediaObject') {
            $storageType = $isThumbnail ? null : $this->mediaObjectManager->getStorageTypeFromClass($mediaObject::class);
            $source = $storageType ? $this->mediaObjectManager->getMediaObject($storageType, $parentId) : null;

            return $source !== null && $this->canView($source, $user, true);
        }

        // DocumentRevisions has no ACL, so its own check passes for anyone.
        if ($this->moduleNameMapper->toLegacy($parentType) === 'DocumentRevisions') {
            $documentId = $this->getRevisionDocumentId($parentId);

            return !empty($documentId) && $this->aclHandler->checkRecordAccess('Documents', 'view', $documentId);
        }

        return $this->aclHandler->checkRecordAccess($parentType, 'view', $parentId);
    }

    protected function getRevisionDocumentId(string $revisionId): ?string
    {
        $documentId = $this->preparedStatementHandler->createQueryBuilder()
            ->select('document_id')
            ->from('document_revisions')
            ->where('id = :id')
            ->andWhere('deleted = 0')
            ->setParameter('id', $revisionId)
            ->fetchOne();

        return is_string($documentId) ? $documentId : null;
    }

    protected function isUploader(MediaObjectInterface $mediaObject, mixed $user): bool
    {
        $userId = $user instanceof User ? $user->getId() : null;

        return !empty($userId) && $mediaObject->getCreatedBy() === $userId;
    }
}
