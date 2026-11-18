<?php

/**
 *    Copyright (C) 2026 Brendan Davidson
 *
 *    All rights reserved.
 *
 *    Redistribution and use in source and binary forms, with or without
 *    modification, are permitted provided that the following conditions are met:
 *
 *    1. Redistributions of source code must retain the above copyright notice,
 *       this list of conditions and the following disclaimer.
 *
 *    2. Redistributions in binary form must reproduce the above copyright
 *       notice, this list of conditions and the following disclaimer in the
 *       documentation and/or other materials provided with the distribution.
 *
 *    THIS SOFTWARE IS PROVIDED ``AS IS'' AND ANY EXPRESS OR IMPLIED WARRANTIES,
 *    INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY
 *    AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
 *    AUTHOR BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY,
 *    OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF
 *    SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS
 *    INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN
 *    CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE)
 *    ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE
 *    POSSIBILITY OF SUCH DAMAGE.
 *
 */

namespace OPNsense\NotifyUpdate;

use OPNsense\Base\BaseModel;
use OPNsense\Base\Messages\Message;

class NotifyUpdate extends BaseModel
{
    /* shown in the GUI instead of stored secrets; submitting it back leaves the stored value untouched */
    const SECRET_PLACEHOLDER = '********';
    const SECRET_FIELDS = ['AuthToken', 'ExtraHeaders'];

    /**
     * return settings with secrets masked, the backend reads the model directly and is not affected
     */
    public function getNodes()
    {
        $nodes = parent::getNodes();
        foreach (self::SECRET_FIELDS as $field) {
            if (!empty($nodes['general'][$field])) {
                $nodes['general'][$field] = self::SECRET_PLACEHOLDER;
            }
        }
        return $nodes;
    }

    /**
     * accept settings from the GUI, keeping stored secrets when the placeholder is submitted
     */
    public function setNodes($data)
    {
        foreach (self::SECRET_FIELDS as $field) {
            if (isset($data['general'][$field]) && $data['general'][$field] === self::SECRET_PLACEHOLDER) {
                unset($data['general'][$field]);
            }
        }
        return parent::setNodes($data);
    }

    public function performValidation($validateFullModel = false)
    {
        $messages = parent::performValidation($validateFullModel);

        $endpoint = trim((string)$this->general->EndpointUrl);
        if ((string)$this->general->Enabled === '1' && $endpoint === '') {
            $messages->appendMessage(new Message(
                gettext('An endpoint URL is required when notifications are enabled.'),
                $this->general->EndpointUrl->__reference
            ));
        } elseif ($endpoint !== '' && !preg_match('#^https?://#i', $endpoint)) {
            $messages->appendMessage(new Message(
                gettext('The endpoint URL must start with http:// or https://.'),
                $this->general->EndpointUrl->__reference
            ));
        }

        foreach (preg_split('/\R/', (string)$this->general->ExtraHeaders) as $line) {
            $line = trim($line);
            if ($line !== '' && !preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+:[ \t]*\S.*$/', $line)) {
                $messages->appendMessage(new Message(
                    gettext('Extra headers must be written as "Name: value", one per line.'),
                    $this->general->ExtraHeaders->__reference
                ));
                break;
            }
        }

        return $messages;
    }
}
