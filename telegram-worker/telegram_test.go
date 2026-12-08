package main

import (
	"bytes"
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

func TestSenderSendPhotoFileIDFallsBackToText(t *testing.T) {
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
		"photo":      "file-id-123",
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

func TestSenderSendPhotoUploadsBytes(t *testing.T) {
	imageBytes := []byte{0x89, 'P', 'N', 'G', 0x0d, 0x0a}
	image := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "image/png")
		_, _ = w.Write(imageBytes)
	}))
	defer image.Close()

	var uploaded []byte
	var filename string
	var fields map[string]string

	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/botTOKEN/sendPhoto" {
			t.Errorf("path = %s", r.URL.Path)
		}
		if err := r.ParseMultipartForm(1 << 20); err != nil {
			t.Fatalf("ParseMultipartForm: %v", err)
		}
		fields = map[string]string{
			"chat_id":    r.FormValue("chat_id"),
			"caption":    r.FormValue("caption"),
			"parse_mode": r.FormValue("parse_mode"),
		}
		file, header, err := r.FormFile("photo")
		if err != nil {
			t.Fatalf("FormFile: %v", err)
		}
		defer file.Close()
		filename = header.Filename
		uploaded, _ = io.ReadAll(file)
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":9}}`)
	}))
	defer telegram.Close()

	sender := &Sender{BaseURL: telegram.URL, Token: "TOKEN", HTTP: telegram.Client()}
	result, err := sender.SendWithFallback(context.Background(), "sendPhoto", map[string]any{
		"chat_id":    "-1001",
		"photo":      image.URL + "/cache/a.png",
		"caption":    "Now showing: 5. A demo",
		"parse_mode": "HTML",
	})
	if err != nil {
		t.Fatalf("SendWithFallback: %v", err)
	}
	if !result.OK || result.MessageID != 9 {
		t.Fatalf("result = %#v", result)
	}
	if !bytes.Equal(uploaded, imageBytes) {
		t.Fatalf("uploaded = %v", uploaded)
	}
	if filename == "" {
		t.Fatal("empty filename")
	}
	if fields["chat_id"] != "-1001" || fields["caption"] != "Now showing: 5. A demo" || fields["parse_mode"] != "HTML" {
		t.Fatalf("fields = %#v", fields)
	}
}

func TestSenderSendPhotoDownloadFailureFallsBackToText(t *testing.T) {
	image := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusInternalServerError)
	}))
	defer image.Close()

	var text string
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/botTOKEN/sendMessage" {
			t.Errorf("path = %s", r.URL.Path)
		}
		body, _ := io.ReadAll(r.Body)
		var params map[string]any
		_ = json.Unmarshal(body, &params)
		text, _ = params["text"].(string)
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":10}}`)
	}))
	defer telegram.Close()

	sender := &Sender{BaseURL: telegram.URL, Token: "TOKEN", HTTP: telegram.Client()}
	result, err := sender.SendWithFallback(context.Background(), "sendPhoto", map[string]any{
		"chat_id": "-1001",
		"photo":   image.URL + "/cache/a.jpg",
		"caption": "Now showing: A demo",
	})
	if err != nil {
		t.Fatalf("SendWithFallback: %v", err)
	}
	if !result.OK || result.MessageID != 10 {
		t.Fatalf("result = %#v", result)
	}
	if text != "Now showing: A demo" {
		t.Fatalf("text = %q", text)
	}
}

func TestSenderSendPhotoRejectedFallsBackToText(t *testing.T) {
	image := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte("image"))
	}))
	defer image.Close()

	var paths []string
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		paths = append(paths, r.URL.Path)
		if r.URL.Path == "/botTOKEN/sendPhoto" {
			_, _ = io.WriteString(w, `{"ok":false,"error_code":400,"description":"wrong file"}`)
			return
		}
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":11}}`)
	}))
	defer telegram.Close()

	sender := &Sender{BaseURL: telegram.URL, Token: "TOKEN", HTTP: telegram.Client()}
	result, err := sender.SendWithFallback(context.Background(), "sendPhoto", map[string]any{
		"chat_id": "-1001",
		"photo":   image.URL + "/cache/a.jpg",
		"caption": "Now showing: A demo",
	})
	if err != nil {
		t.Fatalf("SendWithFallback: %v", err)
	}
	if !result.OK || result.MessageID != 11 {
		t.Fatalf("result = %#v", result)
	}
	if len(paths) != 2 || paths[0] != "/botTOKEN/sendPhoto" || paths[1] != "/botTOKEN/sendMessage" {
		t.Fatalf("paths = %#v", paths)
	}
}
