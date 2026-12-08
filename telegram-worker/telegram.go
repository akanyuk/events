package main

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
	"time"
)

// SendResult is the normalized Bot API answer.
type SendResult struct {
	OK          bool
	MessageID   int64
	ErrorCode   int
	Description string
	RetryAfter  int
}

// Sender posts one Bot API method call.
type Sender struct {
	BaseURL string
	Token   string
	HTTP    *http.Client
}

// NewSender builds a sender from the worker config.
func NewSender(cfg Config) *Sender {
	return &Sender{
		BaseURL: strings.TrimRight(cfg.APIBase, "/"),
		Token:   cfg.BotToken,
		HTTP:    &http.Client{Timeout: cfg.HTTPTimeout},
	}
}

// Send calls the Bot API. A well-formed `{"ok":false}` answer is returned as a
// SendResult (so the worker can ack it); transport and malformed responses are
// returned as errors (so the post stays leased and is retried later).
func (s *Sender) Send(ctx context.Context, method string, params map[string]any) (SendResult, error) {
	body, err := json.Marshal(params)
	if err != nil {
		return SendResult{}, fmt.Errorf("marshal %s params: %w", method, err)
	}

	url := strings.TrimRight(s.BaseURL, "/") + "/bot" + s.Token + "/" + method
	request, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return SendResult{}, fmt.Errorf("build %s request: %w", method, err)
	}
	request.Header.Set("Content-Type", "application/json")
	request.Header.Set("Accept", "application/json")

	response, err := s.httpClient().Do(request)
	if err != nil {
		return SendResult{}, fmt.Errorf("%s request: %w", method, err)
	}
	defer response.Body.Close()

	raw, err := io.ReadAll(io.LimitReader(response.Body, 1<<20))
	if err != nil {
		return SendResult{}, fmt.Errorf("read %s response: %w", method, err)
	}

	var decoded struct {
		OK          bool   `json:"ok"`
		ErrorCode   int    `json:"error_code"`
		Description string `json:"description"`
		Result      struct {
			MessageID int64 `json:"message_id"`
		} `json:"result"`
		Parameters *struct {
			RetryAfter int `json:"retry_after"`
		} `json:"parameters"`
	}
	if err := json.Unmarshal(raw, &decoded); err != nil {
		if response.StatusCode < 200 || response.StatusCode >= 300 {
			return SendResult{}, fmt.Errorf("%s status %d: %s", method, response.StatusCode, strings.TrimSpace(string(raw)))
		}
		return SendResult{}, fmt.Errorf("decode %s response: %w", method, err)
	}

	result := SendResult{
		OK:          decoded.OK,
		MessageID:   decoded.Result.MessageID,
		ErrorCode:   decoded.ErrorCode,
		Description: decoded.Description,
	}
	if decoded.Parameters != nil {
		result.RetryAfter = decoded.Parameters.RetryAfter
	}

	if !decoded.OK && result.ErrorCode == 0 {
		result.ErrorCode = response.StatusCode
	}
	if !decoded.OK && result.Description == "" {
		result.Description = strings.TrimSpace(string(raw))
	}

	return result, nil
}

// SendWithFallback retries a failed `sendPhoto` as `sendMessage` using the
// caption as text. Only photo-shape errors are retried; auth/rate-limit/server
// errors must go back to the site unchanged.
func (s *Sender) SendWithFallback(ctx context.Context, method string, params map[string]any) (SendResult, error) {
	result, err := s.Send(ctx, method, params)
	if err != nil || result.OK || method != "sendPhoto" {
		return result, err
	}

	if result.ErrorCode != http.StatusBadRequest && result.ErrorCode != http.StatusRequestEntityTooLarge {
		return result, nil
	}

	fallback := make(map[string]any, len(params))
	for key, value := range params {
		fallback[key] = value
	}
	fallback["text"] = fallback["caption"]
	delete(fallback, "photo")
	delete(fallback, "caption")

	return s.Send(ctx, "sendMessage", fallback)
}

func (s *Sender) httpClient() *http.Client {
	if s.HTTP != nil {
		return s.HTTP
	}
	return &http.Client{Timeout: 10 * time.Second}
}
