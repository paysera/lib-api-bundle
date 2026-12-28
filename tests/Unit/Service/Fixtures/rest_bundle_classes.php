<?php

/**
 * Copies of the classes of paysera/lib-rest-bundle and paysera/lib-serializer that ErrorBuilder reads.
 * These packages are not installed with this bundle, so the tests declare the classes when they are missing.
 */

namespace Paysera\Bundle\RestBundle\Exception {
    use Exception;

    if (!class_exists(ApiException::class)) {
        class ApiException extends Exception
        {
            private $errorCode;
            private $statusCode;
            private $properties;
            private $data;
            private $violations;

            public function __construct(
                $errorCode,
                $message = null,
                $statusCode = 0,
                $previous = null,
                $properties = null,
                $data = null,
                array $violations = []
            ) {
                parent::__construct((string)$message, 0, $previous);

                $this->errorCode = $errorCode;
                $this->statusCode = $statusCode;
                $this->properties = $properties;
                $this->data = $data;
                $this->violations = $violations;
            }

            public function getErrorCode()
            {
                return $this->errorCode;
            }

            public function getStatusCode()
            {
                return $this->statusCode;
            }

            public function getProperties()
            {
                return $this->properties;
            }

            public function getData()
            {
                return $this->data;
            }

            public function getViolations()
            {
                return $this->violations;
            }
        }
    }
}

namespace Paysera\Component\Serializer\Entity {
    if (!class_exists(Violation::class)) {
        class Violation
        {
            private $field;
            private $code;
            private $message;

            public function getField()
            {
                return $this->field;
            }

            public function setField($field)
            {
                $this->field = $field;

                return $this;
            }

            public function getCode()
            {
                return $this->code;
            }

            public function setCode($code)
            {
                $this->code = $code;

                return $this;
            }

            public function getMessage()
            {
                return $this->message;
            }

            public function setMessage($message)
            {
                $this->message = $message;

                return $this;
            }
        }
    }
}
