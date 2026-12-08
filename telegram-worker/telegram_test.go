package main

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func testSender(t *testing.T, handler http.HandlerFunc) *Sender {
	t.Helper()
	server := httptest.NewServer(handler)
	t.Cleanup(server.Close)

	return &Sender{
		BaseURL: server.URL,
		Token:   "TOKEN",
		HTTP:    server.Client(),
	}
}

func TestSenderSendMessage(t *testing.T) {
	var seen map[string]any
	sender := testSender(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/botTOKEN/sendMessage" {
			t.Errorf("path = %s", r.URL.Path)
		}
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &seen)
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":42}}`)
	})

	result, err := sender.Send(context.Background(), "sendMessage", map[string]any{
		"chat_id": "-1001", "text": "hi", "parse_mode": "HTML",
	})
	if err != nil {
		t.Fatalf("Send: %v", err)
	}
	if !result.OK || result.MessageID != 42 {
		t.Fatalf("result = %#v", result)
	}
	if seen["chat_id"] != "-1001" || seen["text"] != "hi" {
		t.Fatalf("params = %#v", seen)
	}
}

func TestSenderSendPhotoFallsBackToText(t *testing.T) {
	var methods []string
	var fallback map[string]any

	sender := testSender(t, func(w http.ResponseWriter, r *http.Request) {
		method := strings.TrimPrefix(r.URL.Path, "/botTOKEN/")
		methods = append(methods, method)

		body, _ := io.ReadAll(r.Body)
		var params map[string]any
		_ = json.Unmarshal(body, &params)

		if method == "sendPhoto" {
			_, _ = io.WriteString(w, `{"ok":false,"error_code":400,"description":"wrong file"}`)
			return
		}
		fallback = params
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":7}}`)
	})

	result, err := sender.SendWithFallback(context.Background(), "sendPhoto", map[string]any{
		"chat_id":    "-1001",
		"photo":      "https://events.example.org/cache/a.jpg",
		"caption":    "Now showing: A demo",
		"parse_mode": "HTML",
	})
	if err != nil {
		t.Fatalf("SendWithFallback: %v", err)
	}
	if !result.OK || result.MessageID != 7 {
		t.Fatalf("result = %#v", result)
	}
	if len(methods) != 2 || methods[0] != "sendPhoto" || methods[1] != "sendMessage" {
		t.Fatalf("methods = %#v", methods)
	}
	if fallback["text"] != "Now showing: A demo" {
		t.Fatalf("fallback text = %#v", fallback["text"])
	}
	if _, ok := fallback["photo"]; ok {
		t.Fatalf("fallback kept photo: %#v", fallback)
	}
	if _, ok := fallback["caption"]; ok {
		t.Fatalf("fallback kept caption: %#v", fallback)
	}
	if fallback["chat_id"] != "-1001" || fallback["parse_mode"] != "HTML" {
		t.Fatalf("fallback params = %#v", fallback)
	}
}

func TestSenderParsesRateLimit(t *testing.T) {
	sender := testSender(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusTooManyRequests)
		_, _ = io.WriteString(w, `{"ok":false,"error_code":429,"description":"Too Many Requests","parameters":{"retry_after":12}}`)
	})

	result, err := sender.Send(context.Background(), "sendMessage", map[string]any{"chat_id": "-1001", "text": "hi"})
	if err != nil {
		t.Fatalf("Send: %v", err)
	}
	if result.OK || result.ErrorCode != 429 || result.RetryAfter != 12 {
		t.Fatalf("result = %#v", result)
	}
}

func TestSenderReturnsNetworkError(t *testing.T) {
	sender := &Sender{BaseURL: "http://127.0.0.1:1", Token: "T", HTTP: &http.Client{}}
	if _, err := sender.Send(context.Background(), "sendMessage", map[string]any{"chat_id": "1", "text": "x"}); err == nil {
		t.Fatal("expected an error")
	}
}

func TestSenderDoesNotFallbackOnNetworkError(t *testing.T) {
	sender := &Sender{BaseURL: "http://127.0.0.1:1", Token: "T", HTTP: &http.Client{}}
	if _, err := sender.SendWithFallback(context.Background(), "sendPhoto", map[string]any{
		"chat_id": "1", "photo": "x", "caption": "y",
	}); err == nil {
		t.Fatal("expected an error")
	}
}
