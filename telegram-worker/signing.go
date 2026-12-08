package main

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
)

const signaturePrefix = "telegram-outbox\n"

// Canonical builds the signed byte sequence: the fixed prefix followed by the
// exact raw request body.
func Canonical(body []byte) []byte {
	out := make([]byte, 0, len(signaturePrefix)+len(body))
	out = append(out, signaturePrefix...)
	out = append(out, body...)
	return out
}

// Sign returns the lowercase hex HMAC-SHA256 of the canonical request.
func Sign(body []byte, secret string) string {
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write(Canonical(body))
	return hex.EncodeToString(mac.Sum(nil))
}
