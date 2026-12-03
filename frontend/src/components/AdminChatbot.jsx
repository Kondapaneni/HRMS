import { useState, useEffect, useRef } from 'react';
import { useChatbotViewport } from '../hooks/useChatbotViewport';
import {
  MessageSquare, X, RotateCcw, Copy, Check, Plus,
  ArrowUp, Sparkles
} from 'lucide-react';
import api from '../api/axios';
import { useAuth } from '../contexts/AuthContext';
import toast from 'react-hot-toast';

const INITIAL_SUGGESTIONS = [
  { label: 'All Employees', query: 'List all active employees' },
  { label: 'Headcount', query: 'Total employees count' },
  { label: 'IT Department', query: 'Show employees in IT department' },
  { label: 'Corporate Branch', query: 'Show employees in Corporate branch' },
  { label: 'Salaries', query: 'Show salaries overview' },
  { label: 'Attendance', query: 'Attendance today' }
];

const AdminChatbot = () => {
  const { profile } = useAuth();
  const [isOpen, setIsOpen] = useState(false);
  const [inputMessage, setInputMessage] = useState('');
  const [messages, setMessages] = useState(() => {
    try {
      const saved = sessionStorage.getItem('hrms_admin_chat_history');
      if (saved) return JSON.parse(saved);
    } catch { /* Storage may be unavailable. */ }
    const firstName = profile?.firstName || 'Admin';
    const welcomeMsg = {
      role: 'assistant',
      content: `Hi **${firstName}**!\n\nI am your **Admin HR Assistant**. I have full access to all employees' data and can help you with questions like:\n* **Employee Counts** (e.g. "How many employees are active?")\n* **Department Details** (e.g. "Who works in IT?")\n* **Branch Summaries** (e.g. "List employees in Corporate")\n* **Reporting Structure**\n\nAsk me anything about the organization or select one of the suggestions below.`
    };
    return [welcomeMsg];
  });
  const [loading, setLoading] = useState(false);
  const [copiedIndex, setCopiedIndex] = useState(null);
  const [showSuggestionsMenu, setShowSuggestionsMenu] = useState(false);
  const [unreadCount, setUnreadCount] = useState(0);
  const [dynamicSuggestions, setDynamicSuggestions] = useState([]);

  const messageListRef = useRef(null);
  const inputRef = useRef(null);
  const copyTimer = useRef(null);
  const { viewportRef, blocked } = useChatbotViewport('admin', inputRef);
  const visible = isOpen && !blocked;
  const visibleRef = useRef(false);

  useEffect(() => {
    visibleRef.current = visible;
  }, [visible]);

  useEffect(() => () => window.clearTimeout(copyTimer.current), []);

  const openChat = () => {
    setUnreadCount(0);
    setIsOpen(true);
  };
  const closeChat = () => {
    inputRef.current?.blur();
    setShowSuggestionsMenu(false);
    setIsOpen(false);
  };

  const activeSuggestions = dynamicSuggestions.length > 0 ? dynamicSuggestions : INITIAL_SUGGESTIONS;

  // Persist messages to sessionStorage
  useEffect(() => {
    if (messages.length > 0) {
      try {
        sessionStorage.setItem('hrms_admin_chat_history', JSON.stringify(messages));
      } catch { /* Storage may be unavailable. */ }
    }
  }, [messages]);

  // Scroll only the conversation pane; never the page or visual viewport.
  useEffect(() => {
    if (visible && messageListRef.current) {
      messageListRef.current.scrollTop = messageListRef.current.scrollHeight;
    }
  }, [messages, visible, loading]);

  const handleSendMessage = async (textToSend) => {
    const text = typeof textToSend === 'string' ? textToSend.trim() : inputMessage.trim();
    if (!text || loading) return;

    const userMessage = { role: 'user', content: text };
    const updatedMessages = [...messages, userMessage];
    setMessages(updatedMessages);
    setInputMessage('');
    setShowSuggestionsMenu(false);
    setLoading(true);

    try {
      // Build brief history for contextual conversation
      const conversationHistory = updatedMessages
        .slice(-6)
        .map(m => ({
          role: m.role === 'user' ? 'user' : 'model',
          content: m.content
        }));

      const res = await api.post('/admin/chatbot/query', {
        message: text,
        history: conversationHistory
      });

      const botReply = res?.data?.response || "I'm sorry, I couldn't retrieve that information right now. Please try again.";
      const newMessages = [...updatedMessages, { role: 'assistant', content: botReply }];
      setMessages(newMessages);

      if (Array.isArray(res?.data?.suggested_actions) && res.data.suggested_actions.length > 0) {
        setDynamicSuggestions(res.data.suggested_actions.map(s => ({ label: s, query: s })));
      }

      if (!visibleRef.current) {
        setUnreadCount(prev => prev + 1);
      }
    } catch (err) {
      const errorReply = err?.response?.data?.error || "Sorry, I ran into an error retrieving the data. Please check back shortly.";
      setMessages([...updatedMessages, { role: 'assistant', content: `**Notice**: ${errorReply}` }]);
    } finally {
      setLoading(false);
    }
  };

  const handleKeyDown = (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSendMessage();
    }
  };

  const handleResetChat = () => {
    const firstName = profile?.firstName || 'Admin';
    const welcomeMsg = {
      role: 'assistant',
      content: `Conversation reset. How can I assist you with the HR data today, **${firstName}**?`
    };
    setMessages([welcomeMsg]);
    try {
      sessionStorage.setItem('hrms_admin_chat_history', JSON.stringify([welcomeMsg]));
    } catch { /* Storage may be unavailable. */ }
    toast.success('Conversation reset');
  };

  const copyToClipboard = (text, index) => {
    navigator.clipboard.writeText(text);
    setCopiedIndex(index);
    toast.success('Copied to clipboard', { duration: 1500 });
    window.clearTimeout(copyTimer.current);
    copyTimer.current = window.setTimeout(() => setCopiedIndex(null), 2000);
  };

  // Simple clean Markdown renderer
  const renderFormattedContent = (content) => {
    const lines = content.split('\n');
    return lines.map((line, idx) => {
      // Heading 3
      if (line.startsWith('### ')) {
        return (
          <h4 key={idx} className="font-semibold text-[#1f1f1f] text-xs mt-2.5 mb-1 pb-0.5 border-b border-[#f1f3f4]">
            {line.replace('### ', '')}
          </h4>
        );
      }
      // Bullet list
      if (line.trim().startsWith('* ') || line.trim().startsWith('- ')) {
        const itemText = line.trim().replace(/^[*-]\s+/, '');
        return (
          <div key={idx} className="flex items-start gap-1.5 ml-1 my-1 text-xs text-[var(--text-2)] leading-relaxed">
            <span className="text-[var(--brand-deep)] font-bold select-none">•</span>
            <span>{parseInlineMarkdown(itemText)}</span>
          </div>
        );
      }
      // Empty line
      if (!line.trim()) {
        return <div key={idx} className="h-1.5" />;
      }
      // Regular paragraph
      return (
        <p key={idx} className="text-xs leading-relaxed text-[#1f1f1f]">
          {parseInlineMarkdown(line)}
        </p>
      );
    });
  };

  const parseInlineMarkdown = (text) => {
    // Process bold (**text**) and code (`text`)
    const parts = text.split(/(\*\*.*?\*\*|`.*?`)/g);
    return parts.map((part, i) => {
      if (part.startsWith('**') && part.endsWith('**')) {
        return <strong key={i} className="font-semibold text-[#1f1f1f]">{part.slice(2, -2)}</strong>;
      }
      if (part.startsWith('`') && part.endsWith('`')) {
        return (
          <code key={i} className="bg-[var(--surface-alt)] border border-[var(--line)] px-1.5 py-0.5 rounded text-[11px] font-mono text-[var(--brand-deep)]">
            {part.slice(1, -1)}
          </code>
        );
      }
      return part;
    });
  };

  return (
    <div ref={viewportRef} className="chatbot-viewport" data-chatbot-role="admin" data-chatbot-open={visible}>
      {!blocked && (
        <div className="chatbot-fab select-none">
          <button
            type="button"
            onClick={isOpen ? closeChat : openChat}
            aria-label={isOpen ? 'Close chat' : 'Open Admin HR Assistant'}
            aria-expanded={visible}
            aria-controls={visible ? 'admin-chat-panel' : undefined}
            className="relative flex items-center justify-center w-14 h-14 rounded-full bg-[var(--ink)] hover:bg-[var(--ink-2)] text-white shadow-lg shadow-black/15 border border-[var(--line)] focus-visible:ring-2 focus-visible:ring-[var(--brand)] transition-colors cursor-pointer active:scale-95"
          >
            {isOpen ? <X className="w-6 h-6 text-white" /> : (
              <span className="relative">
                <MessageSquare className="w-6 h-6 text-white" />
                {unreadCount > 0 && (
                  <span className="absolute -top-1.5 -right-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-[var(--brand-deep)] text-[10px] font-bold text-white ring-2 ring-[var(--surface)]">
                    {unreadCount}
                  </span>
                )}
              </span>
            )}
          </button>
        </div>
      )}

      {visible && (
          <section
            id="admin-chat-panel"
            role="region"
            aria-label="Admin Assistant"
            className="chatbot-panel flex flex-col bg-[var(--surface)] border border-[var(--line)] rounded-[24px] shadow-2xl overflow-hidden antialiased font-sans"
          >
            {/* Header */}
            <div className="chatbot-header shrink-0 flex items-center justify-between px-4 py-3 border-b border-[var(--line)] bg-[var(--surface)]">
              <div className="flex items-center gap-2.5">
                <div className="w-8 h-8 rounded-[10px] bg-[var(--brand-tint)] border border-[var(--line)] flex items-center justify-center text-[var(--brand-deep)] shrink-0 shadow-2xs">
                  <Sparkles className="w-4 h-4 text-[var(--brand-deep)]" />
                </div>
                <div>
                  <div className="flex items-center gap-1.5">
                    <h3 className="text-sm font-semibold text-[var(--text)] leading-tight">Admin Assistant</h3>
                    <span className="inline-block w-2 h-2 rounded-full bg-[#1F9D55] ring-2 ring-[#1F9D55]/20" title="Online" />
                  </div>
                  <p className="text-[11px] text-[var(--muted)] leading-none mt-0.5">Answers questions on all employees</p>
                </div>
              </div>

              {/* Header Action Buttons */}
              <div className="flex items-center gap-1 text-[var(--muted)]">
                <button
                  type="button"
                  onClick={handleResetChat}
                  title="Start New Conversation"
                  className="p-1.5 rounded-full hover:bg-[var(--surface-alt)] text-[var(--muted)] hover:text-[var(--text)] transition-colors cursor-pointer"
                >
                  <RotateCcw className="w-4 h-4" />
                </button>
                <button
                  type="button"
                  onClick={closeChat}
                  title="Close Assistant"
                  aria-label="Close Assistant"
                  className="p-1.5 rounded-full hover:bg-[var(--surface-alt)] text-[var(--muted)] hover:text-[var(--text)] transition-colors cursor-pointer"
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
            </div>

            {/* Conversation Messages Area */}
            <div ref={messageListRef} className="chatbot-messages flex-1 min-h-0 overflow-y-auto p-4 space-y-3 bg-[var(--bg)] scrollbar-thin">
              {messages.map((msg, index) => {
                const isUser = msg.role === 'user';
                return (
                  <div
                    key={index}
                    className={`flex flex-col ${isUser ? 'items-end' : 'items-start'}`}
                  >
                    <div
                      className={`relative max-w-[86%] rounded-[18px] px-3.5 py-2.5 shadow-2xs text-xs ${
                        isUser
                          ? 'bg-[var(--ink)] text-white rounded-br-[4px]'
                          : 'bg-[var(--surface)] text-[var(--text)] border border-[var(--line)] rounded-bl-[4px]'
                      }`}
                    >
                      {isUser ? (
                        <p className="whitespace-pre-wrap leading-relaxed text-white">{msg.content}</p>
                      ) : (
                        <div className="space-y-1">
                          {renderFormattedContent(msg.content)}
                        </div>
                      )}
                    </div>

                    {/* Copy action for assistant responses */}
                    {!isUser && (
                      <div className="flex items-center gap-1.5 mt-1 ml-1 text-[var(--muted)]">
                        <button
                          type="button"
                          onClick={() => copyToClipboard(msg.content, index)}
                          title="Copy response"
                          className="p-1 rounded-full text-[var(--muted)] hover:text-[var(--brand-deep)] hover:bg-[var(--brand-tint)] transition-colors cursor-pointer"
                        >
                          {copiedIndex === index ? (
                            <Check className="w-3.5 h-3.5 text-[#1F9D55]" />
                          ) : (
                            <Copy className="w-3.5 h-3.5" />
                          )}
                        </button>
                      </div>
                    )}
                  </div>
                );
              })}

              {/* Typing indicator */}
              {loading && (
                <div
                  className="flex items-center gap-1.5 bg-[var(--surface)] px-3.5 py-2.5 rounded-[16px] rounded-bl-[4px] w-fit border border-[var(--line)] shadow-2xs"
                >
                  <span className="w-1.5 h-1.5 rounded-full bg-[var(--brand-deep)] animate-bounce" style={{ animationDelay: '0ms' }} />
                  <span className="w-1.5 h-1.5 rounded-full bg-[var(--brand-deep)] animate-bounce" style={{ animationDelay: '150ms' }} />
                  <span className="w-1.5 h-1.5 rounded-full bg-[var(--brand-deep)] animate-bounce" style={{ animationDelay: '300ms' }} />
                </div>
              )}

            </div>

            {/* Quick Suggestion Chips Carousel */}
            <div className="chatbot-chips shrink-0 px-3 py-2 border-t border-[var(--line)] bg-[var(--surface)]">
              <div className="flex items-center gap-1.5 overflow-x-auto no-scrollbar py-0.5">
                {activeSuggestions.map((sug, idx) => (
                  <button
                    key={idx}
                    type="button"
                    disabled={loading}
                    onClick={() => handleSendMessage(sug.query)}
                    className="shrink-0 text-xs font-medium bg-[var(--surface)] hover:bg-[var(--brand-tint)] text-[var(--text-2)] hover:text-[var(--brand-deep)] border border-[var(--line)] hover:border-[var(--brand)] px-3 py-1 rounded-full shadow-2xs transition-all active:scale-95 cursor-pointer disabled:opacity-50"
                  >
                    {sug.label}
                  </button>
                ))}
              </div>
            </div>

            {/* Input Bar */}
            <div className="chatbot-composer shrink-0 p-3 border-t border-[var(--line)] bg-[var(--surface)]">
              <div className="relative flex items-center bg-[var(--surface-alt)] focus-within:bg-[var(--surface)] border border-[var(--line)] focus-within:border-[var(--brand-deep)] focus-within:ring-2 focus-within:ring-[var(--brand)]/20 rounded-full px-2 py-1.5 transition-all">
                
                {/* Plus (+) Button for quick prompt menu */}
                <button
                  type="button"
                  onClick={() => setShowSuggestionsMenu(prev => !prev)}
                  title="Suggested questions"
                  className="p-1.5 text-[var(--muted)] hover:text-[var(--brand-deep)] rounded-full hover:bg-[var(--brand-tint)] transition-colors cursor-pointer"
                >
                  <Plus className={`w-4 h-4 transition-transform duration-200 ${showSuggestionsMenu ? 'rotate-45 text-[var(--brand-deep)]' : ''}`} />
                </button>

                {/* Text input */}
                <input
                  ref={inputRef}
                  type="text"
                  value={inputMessage}
                  onChange={(e) => setInputMessage(e.target.value)}
                  onKeyDown={handleKeyDown}
                  placeholder="Ask about employees, departments, branches..."
                  disabled={loading}
                  aria-label="Chat message"
                  className="chatbot-input min-w-0 flex-1 bg-transparent px-2.5 text-xs text-[var(--text)] placeholder-[var(--muted)] focus:outline-none disabled:opacity-60"
                >
                </input>

                {/* Send Button */}
                <button
                  type="button"
                  onClick={() => handleSendMessage()}
                  disabled={!inputMessage.trim() || loading}
                  title="Send message"
                  className="w-8 h-8 rounded-full bg-[var(--ink)] text-white flex items-center justify-center hover:bg-[var(--ink-2)] disabled:bg-[var(--surface-alt)] disabled:text-[var(--muted)] transition-all shrink-0 active:scale-95 shadow-xs cursor-pointer disabled:cursor-not-allowed"
                >
                  <ArrowUp className="w-4 h-4 stroke-[2.5]" />
                </button>
              </div>

              {/* Suggestions Popup Popover */}
              {showSuggestionsMenu && (
                  <div
                    className="chatbot-suggestions absolute bottom-16 left-4 right-4 bg-[var(--surface)] border border-[var(--line)] rounded-[20px] p-2.5 shadow-xl z-20"
                  >
                    <div className="flex items-center justify-between pb-1.5 mb-1.5 border-b border-[var(--line)] px-2">
                      <span className="text-[11px] font-semibold text-[var(--muted)] uppercase tracking-wider">Suggested Topics</span>
                      <button 
                        type="button"
                        onClick={() => setShowSuggestionsMenu(false)} 
                        className="text-[var(--muted)] hover:text-[var(--text)] p-0.5 rounded-full cursor-pointer"
                      >
                        <X className="w-3.5 h-3.5" />
                      </button>
                    </div>
                    <div className="chatbot-suggestion-list min-h-0 overflow-y-auto space-y-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                      {activeSuggestions.map((sug, i) => (
                        <button
                          key={i}
                          type="button"
                          onClick={() => handleSendMessage(sug.query)}
                          className="w-full text-left px-3 py-1.5 text-xs font-medium text-[var(--text-2)] hover:text-[var(--brand-deep)] hover:bg-[var(--brand-tint)] rounded-full transition-colors cursor-pointer flex items-center justify-between group"
                        >
                          <span>{sug.label}</span>
                          <span className="text-[10px] text-[var(--brand-deep)] opacity-0 group-hover:opacity-100 transition-opacity">Ask</span>
                        </button>
                      ))}
                    </div>
                  </div>
                )}
            </div>
          </section>
        )}
    </div>
  );
};

export default AdminChatbot;
