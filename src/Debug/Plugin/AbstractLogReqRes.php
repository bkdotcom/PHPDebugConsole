<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.1
 */

namespace bdk\Debug\Plugin;

use bdk\HttpMessage\Utility\ContentType;
use bdk\Utility\StringUtil;
use Psr\Http\Message\MessageInterface;

/**
 * Helper methods for LogRequest & LogResponse
 */
class AbstractLogReqRes
{
    /** @var array<string,mixed> */
    protected $cfg = array(
        'channelKey' => 'request-response',
        'channelOptions' => array(
            'channelIcon' => ':send-receive:',
            'channelName' => 'channel.request-response|trans',
            'channelSort' => 10,
            'nested' => false,
        ),
    );

    /** @var \bdk\Debug|null */
    protected $debug;

    /** @var string */
    protected $headerStyle = 'width:auto; font-size:110%; font-weight:bold; padding:0.25em 0.5em; text-indent:0; border-bottom:var(--color-ui-border) 1px solid; background: linear-gradient(0deg, rgba(0,0,0,0.1) 0%, rgba(255,255,255,0.1) 100%);';

    /**
     * Display warning if body doesn't match supplied Content-Type
     *
     * If JSON or XML is posted using the default application/x-www-form-urlencoded Content-Type
     *   $_POST will be improperly populated
     *
     * @param string|null $contentTypeDetected Detected Content-Type
     * @param string|null $contentTypeUser     User provided Content-Type (request or response)
     * @param string|null $requestMethod       (null) Request method (or `null` if testing response)
     *
     * @return void
     */
    protected function assertCorrectContentType($contentTypeDetected, $contentTypeUser, $requestMethod = null)
    {
        $contentTypeDetected = \preg_replace('/\s*[;,].*$/', '', (string) $contentTypeDetected);
        $contentTypeUser = \preg_replace('/\s*[;,].*$/', '', (string) $contentTypeUser);
        if ($contentTypeDetected === $contentTypeUser) {
            return;
        }
        $message = $requestMethod
            ? ($contentTypeUser ? 'request.incorrect.contentType' : 'request.without.contentType')
            : ($contentTypeUser ? 'response.incorrect.contentType' : 'response.without.contentType');
        $message = $this->debug->i18n->trans($message, array(
            'contentTypeDetected' => $contentTypeDetected,
        ));
        $formTypes = [ContentType::FORM, ContentType::FORM_MULTIPART];
        if ($requestMethod === 'POST' && \in_array($contentTypeUser, $formTypes, true)) {
            $message .= "\n" . $this->debug->i18n->trans('request.use.php.input');
        }
        $this->debug->warn($message, $this->debug->meta(array(
            'file' => null,
            'line' => null,
        )));
    }

    /**
     * Display warning if body contains BOM
     *
     * @param string $content Response body
     *
     * @return void
     */
    protected function assertNoBomInContent($content)
    {
        $haveBom = \preg_match('/^' . StringUtil::BOM . '/', $content) === 1;
        if ($haveBom === false) {
            return;
        }
        $message = $this->debug->i18n->trans('response.body.contains.bom');
        $this->debug->warn($message, $this->debug->meta(array(
            'file' => null,
            'line' => null,
        )));
    }

    /**
     * Inspect content to determine mime-type
     *
     * @param MessageInterface $message Request or Response
     *
     * @return string|null The detected content-type.  may contain the supplied character encoding / boundary
     */
    protected function detectContentType(MessageInterface $message)
    {
        $mediaTypeDetected = $this->debug->stringUtil->contentType($message->getBody());
        $xmlTypes = [ContentType::XML, ContentType::XML_APP];
        $messageContentType = $message->getHeaderLine('Content-Type');
        $contentTypeParts = \preg_split('/\s*[;,]\s*/', $messageContentType);
        $messageMediaType = $contentTypeParts[0];
        $messageMediaTypeIsXml = \in_array($messageMediaType, $xmlTypes, true)
            || \preg_match('/application\\/\S+\+xml/', $messageMediaType) === 1;
        if (
            \array_filter([
                \in_array($mediaTypeDetected, $xmlTypes, true) && $messageMediaTypeIsXml,
                $mediaTypeDetected === ContentType::TXT && \in_array($messageMediaType, [ContentType::FORM, ContentType::FORM_MULTIPART], true),
                $mediaTypeDetected === 'application/x-empty',
            ])
        ) {
            $mediaTypeDetected = $messageMediaType;
        }
        return $mediaTypeDetected;
    }
}
