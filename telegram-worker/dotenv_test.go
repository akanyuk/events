package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func writeEnvFile(t *testing.T, content string) string {
	t.Helper()
	path := filepath.Join(t.TempDir(), ".env")
	if err := os.WriteFile(path, []byte(content), 0o600); err != nil {
		t.Fatalf("write env file: %v", err)
	}
	return path
}

func TestLoadEnvFile(t *testing.T) {
	path := writeEnvFile(t, `
# comment
EVENTS_SITE_URL=https://events.example.org
export TELEGRAM_BOT_TOKEN="token with spaces"
TELEGRAM_WORKER_SECRET='secret'
EMPTY=
TELEGRAM_WORKER_ID=vps-1 # inline comments are values
`)

	values, err := LoadEnvFile(path)
	if err != nil {
		t.Fatalf("LoadEnvFile: %v", err)
	}

	if values["EVENTS_SITE_URL"] != "https://events.example.org" {
		t.Fatalf("site = %q", values["EVENTS_SITE_URL"])
	}
	if values["TELEGRAM_BOT_TOKEN"] != "token with spaces" {
		t.Fatalf("token = %q", values["TELEGRAM_BOT_TOKEN"])
	}
	if values["TELEGRAM_WORKER_SECRET"] != "secret" {
		t.Fatalf("secret = %q", values["TELEGRAM_WORKER_SECRET"])
	}
	if values["EMPTY"] != "" {
		t.Fatalf("empty = %q", values["EMPTY"])
	}
	if values["TELEGRAM_WORKER_ID"] != "vps-1 # inline comments are values" {
		t.Fatalf("worker id = %q", values["TELEGRAM_WORKER_ID"])
	}
}

func TestLoadEnvFileLastValueWins(t *testing.T) {
	path := writeEnvFile(t, "A=1\nA=2\n")
	values, err := LoadEnvFile(path)
	if err != nil {
		t.Fatalf("LoadEnvFile: %v", err)
	}
	if values["A"] != "2" {
		t.Fatalf("A = %q", values["A"])
	}
}

func TestLoadEnvFileRejectsInvalidLine(t *testing.T) {
	path := writeEnvFile(t, "GOOD=1\nBROKEN\n")
	_, err := LoadEnvFile(path)
	if err == nil {
		t.Fatal("expected an error")
	}
	if !strings.Contains(err.Error(), "line 2") {
		t.Fatalf("error = %v", err)
	}
}

func TestLoadEnvFileMissingFile(t *testing.T) {
	if _, err := LoadEnvFile(filepath.Join(t.TempDir(), "missing.env")); err == nil {
		t.Fatal("expected an error")
	}
}
