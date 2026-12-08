package main

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"testing"
)

func TestCanonicalPrependsPrefix(t *testing.T) {
	got := string(Canonical([]byte(`{"action":"pull"}`)))
	want := "telegram-outbox\n{\"action\":\"pull\"}"
	if got != want {
		t.Fatalf("Canonical = %q", got)
	}
}

func TestSignMatchesHMACSHA256(t *testing.T) {
	body := []byte(`{"action":"pull","ts":1700000000}`)
	mac := hmac.New(sha256.New, []byte("secret"))
	mac.Write([]byte("telegram-outbox\n"))
	mac.Write(body)
	want := hex.EncodeToString(mac.Sum(nil))

	if got := Sign(body, "secret"); got != want {
		t.Fatalf("Sign = %q, want %q", got, want)
	}
}
