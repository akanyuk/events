package main

import (
	"bytes"
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestRunRequiresConfig(t *testing.T) {
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-once"}, env(map[string]string{}), &stdout, &stderr)
	if code != 2 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if !strings.Contains(stderr.String(), "EVENTS_SITE_URL") {
		t.Fatalf("stderr = %s", stderr.String())
	}
}

func TestRunTestRequiresChatID(t *testing.T) {
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-test"}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "token",
	}), &stdout, &stderr)
	if code != 2 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if !strings.Contains(stderr.String(), "chat-id") {
		t.Fatalf("stderr = %s", stderr.String())
	}
}

func TestRunTestSendsMessage(t *testing.T) {
	var path string
	var params map[string]any

	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		path = r.URL.Path
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &params)
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":55}}`)
	}))
	defer telegram.Close()

	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-test", "-chat-id", "-1001", "-text", "hello"}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      telegram.URL,
	}), &stdout, &stderr)

	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if path != "/botTOKEN/sendMessage" {
		t.Fatalf("path = %s", path)
	}
	if params["chat_id"] != "-1001" || params["text"] != "hello" {
		t.Fatalf("params = %#v", params)
	}
	if !strings.Contains(stdout.String(), "55") {
		t.Fatalf("stdout = %s", stdout.String())
	}
}

func TestRunOncePullsSendsAndAcks(t *testing.T) {
	var actions []string
	var ack map[string]any

	site := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/telegram/outbox" {
			t.Errorf("path = %s", r.URL.Path)
		}
		body, _ := io.ReadAll(r.Body)
		if got := r.Header.Get("X-Telegram-Signature"); got != Sign(body, "secret") {
			t.Errorf("signature = %q", got)
		}

		var request map[string]any
		_ = json.Unmarshal(body, &request)
		action, _ := request["action"].(string)
		actions = append(actions, action)

		if action == "pull" {
			_, _ = io.WriteString(w, `{"ok":true,"posts":[
				{"id":3,"method":"sendMessage","params":{"chat_id":"-1001","text":"hi"},"expires_at":1700000060}
			]}`)
			return
		}
		ack = request
		_, _ = io.WriteString(w, `{"ok":true}`)
	}))
	defer site.Close()

	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":77}}`)
	}))
	defer telegram.Close()

	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-once"}, env(map[string]string{
		"EVENTS_SITE_URL":        site.URL,
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      telegram.URL,
	}), &stdout, &stderr)

	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if len(actions) != 2 || actions[0] != "pull" || actions[1] != "ack" {
		t.Fatalf("actions = %#v", actions)
	}
	if ack["ok"] != true || ack["message_id"].(float64) != 77 {
		t.Fatalf("ack = %#v", ack)
	}
}

func TestRunOncePullError(t *testing.T) {
	site := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusServiceUnavailable)
		_, _ = io.WriteString(w, `{"errors":{"general":"down"}}`)
	}))
	defer site.Close()

	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-once"}, env(map[string]string{
		"EVENTS_SITE_URL":        site.URL,
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      "http://127.0.0.1:1",
	}), &stdout, &stderr)

	if code != 1 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if !strings.Contains(stderr.String(), "503") {
		t.Fatalf("stderr = %s", stderr.String())
	}
}

func TestRunLoadsEnvFile(t *testing.T) {
	var params map[string]any

	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &params)
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":66}}`)
	}))
	defer telegram.Close()

	envFile := writeEnvFile(t, ""+
		"EVENTS_SITE_URL=https://events.example.org\n"+
		"TELEGRAM_WORKER_SECRET=secret\n"+
		"TELEGRAM_BOT_TOKEN=TOKEN\n"+
		"TELEGRAM_API_BASE="+telegram.URL+"\n")

	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-env-file", envFile, "-test", "-chat-id", "@chan", "-text", "hello"}, env(map[string]string{}), &stdout, &stderr)
	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if params["chat_id"] != "@chan" || params["text"] != "hello" {
		t.Fatalf("params = %#v", params)
	}
}

func TestRunEnvOverridesEnvFile(t *testing.T) {
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":66}}`)
	}))
	defer telegram.Close()

	envFile := writeEnvFile(t, ""+
		"EVENTS_SITE_URL=https://events.example.org\n"+
		"TELEGRAM_WORKER_SECRET=secret\n"+
		"TELEGRAM_BOT_TOKEN=TOKEN\n"+
		"TELEGRAM_API_BASE=http://127.0.0.1:1\n")

	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-env-file", envFile, "-test", "-chat-id", "@chan"}, env(map[string]string{
		"TELEGRAM_API_BASE": telegram.URL,
	}), &stdout, &stderr)
	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
}

func TestRunWritesLogFile(t *testing.T) {
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":66}}`)
	}))
	defer telegram.Close()

	logPath := filepath.Join(t.TempDir(), "worker.log")
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{
		"-test", "-chat-id", "@chan", "-verbose",
	}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      telegram.URL,
		"TELEGRAM_LOG_FILE":      logPath,
	}), &stdout, &stderr)

	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	logged, err := os.ReadFile(logPath)
	if err != nil {
		t.Fatalf("read log: %v", err)
	}
	if !strings.Contains(string(logged), "starting") {
		t.Fatalf("log = %s", logged)
	}
	if !strings.Contains(string(logged), "test message sent: message_id=66") {
		t.Fatalf("log = %s", logged)
	}
}

func TestRunUsesEnvLogFile(t *testing.T) {
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":66}}`)
	}))
	defer telegram.Close()

	logPath := filepath.Join(t.TempDir(), "env.log")
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-test", "-chat-id", "@chan"}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      telegram.URL,
		"TELEGRAM_LOG_FILE":      logPath,
	}), &stdout, &stderr)

	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if _, err := os.Stat(logPath); err != nil {
		t.Fatalf("log file: %v", err)
	}
}

func TestRunRejectsUnwritableLogFile(t *testing.T) {
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{
		"-test", "-chat-id", "@chan",
	}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_LOG_FILE":      filepath.Join(t.TempDir(), "missing", "worker.log"),
	}), &stdout, &stderr)

	if code != 2 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if !strings.Contains(stderr.String(), "log file") {
		t.Fatalf("stderr = %s", stderr.String())
	}
}

func TestRunRejectsLogFileFlag(t *testing.T) {
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{
		"-test", "-chat-id", "@chan", "-log-file", filepath.Join(t.TempDir(), "worker.log"),
	}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
	}), &stdout, &stderr)

	if code != 2 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	if !strings.Contains(stderr.String(), "flag provided but not defined: -log-file") {
		t.Fatalf("stderr = %s", stderr.String())
	}
}

func TestRunWithoutVerboseDoesNotLogSuccess(t *testing.T) {
	telegram := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"result":{"message_id":66}}`)
	}))
	defer telegram.Close()

	logPath := filepath.Join(t.TempDir(), "quiet.log")
	var stdout, stderr bytes.Buffer
	code := run(context.Background(), []string{"-test", "-chat-id", "@chan"}, env(map[string]string{
		"EVENTS_SITE_URL":        "https://events.example.org",
		"TELEGRAM_WORKER_SECRET": "secret",
		"TELEGRAM_BOT_TOKEN":     "TOKEN",
		"TELEGRAM_API_BASE":      telegram.URL,
		"TELEGRAM_LOG_FILE":      logPath,
	}), &stdout, &stderr)

	if code != 0 {
		t.Fatalf("code = %d, stderr = %s", code, stderr.String())
	}
	logged, err := os.ReadFile(logPath)
	if err != nil {
		t.Fatalf("read log: %v", err)
	}
	if strings.Contains(string(logged), "test message sent") {
		t.Fatalf("success logged without verbose: %s", logged)
	}
}
