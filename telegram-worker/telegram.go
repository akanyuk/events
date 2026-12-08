package main

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"mime/multipart"
	"net/http"
	"net/url"
	"path"
	"strings"
	"time"
)

const maxPhotoBytes = 10 << 20 // Telegram's photo limit is 10 MB.

// SendResult is the normalized Bot API answer.
type SendResult struct {
	OK          bool
	Method      string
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

// Send calls the Bot API with a JSON body. A well-formed `{"ok":false}` answer
// is returned as a SendResult (so the worker can ack it); transport and
// malformed responses are returned as errors (so the post stays leased).
func (s *Sender) Send(ctx context.Context, method string, params map[string]any) (SendResult, error) {
	body, err := json.Marshal(params)
	if err != nil {
		return SendResult{}, fmt.Errorf("marshal %s params: %w", method, err)
	}

	return s.do(ctx, method, "application/json", body)
}

// SendWithFallback uploads `sendPhoto` images as multipart files: Telegram must
// not be asked to fetch a URL that may be unreachable from its network. Any
// download or photo-shape failure falls back to a text message with the caption.
func (s *Sender) SendWithFallback(ctx context.Context, method string, params map[string]any) (SendResult, error) {
	if method == "sendPhoto" {
		if photo, ok := params["photo"].(string); ok && isHTTPURL(photo) {
			result, err := s.sendPhotoUpload(ctx, params, photo)
			if err == nil && result.OK {
				return result, nil
			}

			return s.sendTextFallback(ctx, params)
		}
	}

	result, err := s.Send(ctx, method, params)
	if err != nil || result.OK || method != "sendPhoto" {
		return result, err
	}

	if result.ErrorCode != http.StatusBadRequest && result.ErrorCode != http.StatusRequestEntityTooLarge {
		return result, nil
	}

	return s.sendTextFallback(ctx, params)
}

func (s *Sender) sendPhotoUpload(ctx context.Context, params map[string]any, photoURL string) (SendResult, error) {
	photo, filename, err := s.downloadPhoto(ctx, photoURL)
	if err != nil {
		return SendResult{}, err
	}

	var body bytes.Buffer
	writer := multipart.NewWriter(&body)

	for _, key := range []string{"chat_id", "caption", "parse_mode"} {
		if value, ok := params[key]; ok {
			if err := writer.WriteField(key, fmt.Sprint(value)); err != nil {
				return SendResult{}, fmt.Errorf("write %s field: %w", key, err)
			}
		}
	}

	part, err := writer.CreateFormFile("photo", filename)
	if err != nil {
		return SendResult{}, fmt.Errorf("create photo part: %w", err)
	}
	if _, err := part.Write(photo); err != nil {
		return SendResult{}, fmt.Errorf("write photo part: %w", err)
	}
	if err := writer.Close(); err != nil {
		return SendResult{}, fmt.Errorf("close multipart body: %w", err)
	}

	return s.do(ctx, "sendPhoto", writer.FormDataContentType(), body.Bytes())
}

func (s *Sender) downloadPhoto(ctx context.Context, photoURL string) ([]byte, string, error) {
	request, err := http.NewRequestWithContext(ctx, http.MethodGet, photoURL, nil)
	if err != nil {
		return nil, "", fmt.Errorf("build photo request: %w", err)
	}

	response, err := s.httpClient().Do(request)
	if err != nil {
		return nil, "", fmt.Errorf("download photo: %w", err)
	}
	defer response.Body.Close()

	if response.StatusCode < 200 || response.StatusCode >= 300 {
		return nil, "", fmt.Errorf("download photo status %d", response.StatusCode)
	}
	if response.ContentLength > maxPhotoBytes {
		return nil, "", fmt.Errorf("photo is larger than %d bytes", maxPhotoBytes)
	}

	photo, err := io.ReadAll(io.LimitReader(response.Body, maxPhotoBytes+1))
	if err != nil {
		return nil, "", fmt.Errorf("read photo: %w", err)
	}
	if len(photo) == 0 {
		return nil, "", fmt.Errorf("photo is empty")
	}
	if len(photo) > maxPhotoBytes {
		return nil, "", fmt.Errorf("photo is larger than %d bytes", maxPhotoBytes)
	}

	filename := "photo.jpg"
	if parsed, err := url.Parse(photoURL); err == nil {
		if base := path.Base(parsed.Path); base != "." && base != "/" && base != "" {
			filename = base
		}
	}

	return photo, filename, nil
}

func (s *Sender) sendTextFallback(ctx context.Context, params map[string]any) (SendResult, error) {
	fallback := make(map[string]any, len(params))
	for key, value := range params {
		fallback[key] = value
	}
	fallback["text"] = fallback["caption"]
	delete(fallback, "photo")
	delete(fallback, "caption")

	return s.Send(ctx, "sendMessage", fallback)
}

func (s *Sender) do(ctx context.Context, method, contentType string, body []byte) (SendResult, error) {
	url := strings.TrimRight(s.BaseURL, "/") + "/bot" + s.Token + "/" + method
	request, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return SendResult{}, fmt.Errorf("build %s request: %w", method, err)
	}
	request.Header.Set("Content-Type", contentType)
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

	return parseTelegramResponse(method, response.StatusCode, raw)
}

func parseTelegramResponse(method string, statusCode int, raw []byte) (SendResult, error) {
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
		if statusCode < 200 || statusCode >= 300 {
			return SendResult{}, fmt.Errorf("%s status %d: %s", method, statusCode, strings.TrimSpace(string(raw)))
		}
		return SendResult{}, fmt.Errorf("decode %s response: %w", method, err)
	}

	result := SendResult{
		OK:          decoded.OK,
		Method:      method,
		MessageID:   decoded.Result.MessageID,
		ErrorCode:   decoded.ErrorCode,
		Description: decoded.Description,
	}
	if decoded.Parameters != nil {
		result.RetryAfter = decoded.Parameters.RetryAfter
	}

	if !decoded.OK && result.ErrorCode == 0 {
		result.ErrorCode = statusCode
	}
	if !decoded.OK && result.Description == "" {
		result.Description = strings.TrimSpace(string(raw))
	}

	return result, nil
}

func isHTTPURL(value string) bool {
	return strings.HasPrefix(value, "http://") || strings.HasPrefix(value, "https://")
}

func (s *Sender) httpClient() *http.Client {
	if s.HTTP != nil {
		return s.HTTP
	}
	return &http.Client{Timeout: 10 * time.Second}
}
