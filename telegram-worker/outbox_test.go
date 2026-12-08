package main

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

func testOutbox(t *testing.T, secret string, now time.Time, handler http.HandlerFunc) (*OutboxClient, *httptest.Server) {
	t.Helper()
	server := httptest.NewServer(handler)
	t.Cleanup(server.Close)

	client := &OutboxClient{
		SiteURL:  server.URL,
		Secret:   secret,
		WorkerID: "test-worker",
		HTTP:     server.Client(),
		Now:      func() time.Time { return now },
	}
	return client, server
}

func TestOutboxPullSignsAndParses(t *testing.T) {
	now := time.Unix(1700000000, 0)
	var seen map[string]any

	client, _ := testOutbox(t, "secret", now, func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodPost {
			t.Errorf("method = %s", r.Method)
		}
		body, _ := io.ReadAll(r.Body)
		if got := r.Header.Get("X-Telegram-Signature"); got != Sign(body, "secret") {
			t.Errorf("signature = %q, body = %s", got, body)
		}
		_ = json.Unmarshal(body, &seen)

		w.Header().Set("Content-Type", "application/json")
		_, _ = io.WriteString(w, `{"ok":true,"posts":[{"id":7,"method":"sendMessage","params":{"chat_id":"-1001","text":"hi"},"expires_at":1700000060}]}`)
	})

	posts, err := client.Pull(context.Background(), 5)
	if err != nil {
		t.Fatalf("Pull: %v", err)
	}
	if seen["action"] != "pull" || seen["worker_id"] != "test-worker" {
		t.Fatalf("request = %#v", seen)
	}
	if seen["ts"].(float64) != 1700000000 || seen["limit"].(float64) != 5 {
		t.Fatalf("request = %#v", seen)
	}
	if len(posts) != 1 || posts[0].ID != 7 || posts[0].Method != "sendMessage" {
		t.Fatalf("posts = %#v", posts)
	}
	if posts[0].Params["chat_id"] != "-1001" || posts[0].Params["text"] != "hi" {
		t.Fatalf("params = %#v", posts[0].Params)
	}
	if posts[0].ExpiresAt != 1700000060 {
		t.Fatalf("expires_at = %d", posts[0].ExpiresAt)
	}
}

func TestOutboxAckSuccess(t *testing.T) {
	now := time.Unix(1700000000, 0)
	var seen map[string]any

	client, _ := testOutbox(t, "secret", now, func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &seen)
		_, _ = io.WriteString(w, `{"ok":true}`)
	})

	err := client.Ack(context.Background(), Ack{ID: 7, OK: true, MessageID: 456})
	if err != nil {
		t.Fatalf("Ack: %v", err)
	}
	if seen["action"] != "ack" || seen["id"].(float64) != 7 || seen["ok"] != true {
		t.Fatalf("request = %#v", seen)
	}
	if seen["message_id"].(float64) != 456 {
		t.Fatalf("message_id = %#v", seen["message_id"])
	}
}

func TestOutboxAckFailure(t *testing.T) {
	now := time.Unix(1700000000, 0)
	var seen map[string]any

	client, _ := testOutbox(t, "secret", now, func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &seen)
		_, _ = io.WriteString(w, `{"ok":true}`)
	})

	err := client.Ack(context.Background(), Ack{
		ID: 7, OK: false, ErrorCode: 429, Description: "Too Many Requests", RetryAfter: 12,
	})
	if err != nil {
		t.Fatalf("Ack: %v", err)
	}
	if seen["ok"] != false || seen["error_code"].(float64) != 429 || seen["retry_after"].(float64) != 12 {
		t.Fatalf("request = %#v", seen)
	}
	if seen["description"] != "Too Many Requests" {
		t.Fatalf("description = %#v", seen["description"])
	}
}

func TestOutboxPullHTTPError(t *testing.T) {
	now := time.Unix(1700000000, 0)
	client, _ := testOutbox(t, "secret", now, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusServiceUnavailable)
		_, _ = io.WriteString(w, `{"errors":{"general":"not configured"}}`)
	})

	if _, err := client.Pull(context.Background(), 5); err == nil {
		t.Fatal("expected an error")
	} else if !strings.Contains(err.Error(), "503") {
		t.Fatalf("error = %v", err)
	}
}

func TestOutboxPullRejectsNotOK(t *testing.T) {
	now := time.Unix(1700000000, 0)
	client, _ := testOutbox(t, "secret", now, func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":false}`)
	})

	if _, err := client.Pull(context.Background(), 5); err == nil {
		t.Fatal("expected an error")
	}
}
