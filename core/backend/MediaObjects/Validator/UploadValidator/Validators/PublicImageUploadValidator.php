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

namespace App\MediaObjects\Validator\UploadValidator\Validators;

use App\MediaObjects\Validator\UploadValidator\UploadValidatorInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// Public images are served unauthenticated, as static files, from the SuiteCRM origin, so
// anything scriptable stored here is stored XSS. Hardcoded rather than driven by
// valid_image_ext / upload_badext, which existing installs keep in config.php.
class PublicImageUploadValidator implements UploadValidatorInterface
{
    protected const BLOCKED_EXTENSIONS = ['svg', 'svgz'];

    public function getKey(): string
    {
        return 'public-image-upload-validator';
    }

    public function getStorageType(): string
    {
        return 'public-images';
    }

    public function getErrorMessageLabelKey(): string
    {
        return 'LBL_UNSUPPORTED_IMAGE_TYPE';
    }

    public function validate($value, string $storageType, Constraint $constraint, ExecutionContextInterface $context): void
    {
        if (!$value instanceof File) {
            return;
        }

        // The stored extension comes from the detected MIME type, not the client name.
        $mimeType = strtolower((string)$value->getMimeType());
        $isRasterImage = str_starts_with($mimeType, 'image/') && !str_starts_with($mimeType, 'image/svg');

        $clientExtension = $value instanceof UploadedFile
            ? strtolower($value->getClientOriginalExtension())
            : '';

        if ($isRasterImage && !in_array($clientExtension, self::BLOCKED_EXTENSIONS, true)) {
            return;
        }

        $context->buildViolation($this->getErrorMessageLabelKey())->addViolation();
    }
}
