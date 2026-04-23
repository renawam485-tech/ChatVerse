<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Global Chat') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <div id="messages-container" class="h-96 overflow-y-auto mb-4 p-4 bg-gray-50 rounded-lg">
                        <div id="messages" class="space-y-3">
                            @foreach ($messages as $message)
                                <div class="message flex {{ $message->user_id === auth()->id() ? 'justify-end' : 'justify-start' }}"
                                    data-message-id="{{ $message->id }}">
                                    <div class="max-w-xs lg:max-w-md">
                                        <div
                                            class="flex items-start gap-2 {{ $message->user_id === auth()->id() ? 'flex-row-reverse' : '' }}">
                                            <div class="flex-shrink-0">
                                                <div
                                                    class="w-8 h-8 rounded-full bg-blue-500 flex items-center justify-center text-white text-sm font-semibold">
                                                    {{ substr($message->user->name, 0, 1) }}
                                                </div>
                                            </div>
                                            <div>
                                                <div
                                                    class="text-xs text-gray-600 mb-1 {{ $message->user_id === auth()->id() ? 'text-right' : '' }}">
                                                    {{ $message->user->name }}
                                                </div>
                                                <div
                                                    class="px-4 py-2 rounded-lg {{ $message->user_id === auth()->id() ? 'bg-blue-500 text-white' : 'bg-white border border-gray-200' }}">
                                                    {{ $message->content }}
                                                </div>
                                                <div
                                                    class="text-xs text-gray-500 mt-1 {{ $message->user_id === auth()->id() ? 'text-right' : '' }}">
                                                    {{ $message->created_at->diffForHumans() }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <form id="chat-form" class="flex gap-2">
                        @csrf
                        <input type="text" id="message-input" name="content" placeholder="Type your message..."
                            class="flex-1 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                            maxlength="1000" required>
                        <button type="submit"
                            class="px-6 py-2 bg-blue-500 text-white rounded-md hover:bg-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:opacity-50">
                            Send
                        </button>
                    </form>

                    <div id="error-message" class="mt-2 text-red-600 text-sm hidden"></div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script type="module">
            import Echo from 'laravel-echo';
            import Pusher from 'pusher-js';

            window.Pusher = Pusher;

            window.Echo = new Echo({
                broadcaster: 'reverb',
                key: import.meta.env.VITE_REVERB_APP_KEY,
                wsHost: import.meta.env.VITE_REVERB_HOST,
                wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
                wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
                forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
                enabledTransports: ['ws', 'wss'],
            });

            const messagesContainer = document.getElementById('messages-container');
            const messagesDiv = document.getElementById('messages');
            const chatForm = document.getElementById('chat-form');
            const messageInput = document.getElementById('message-input');
            const errorMessage = document.getElementById('error-message');
            const currentUserId = {{ auth()->id() }};

            function scrollToBottom() {
                messagesContainer.scrollTop = messagesContainer.scrollHeight;
            }

            function createMessageElement(message, isOwn = false) {
                const messageDiv = document.createElement('div');
                messageDiv.className = `message flex ${isOwn ? 'justify-end' : 'justify-start'}`;
                messageDiv.dataset.messageId = message.id;

                const initial = message.user.name.charAt(0).toUpperCase();
                const timeAgo = new Date(message.created_at).toLocaleTimeString();

                messageDiv.innerHTML = `
                <div class="max-w-xs lg:max-w-md">
                    <div class="flex items-start gap-2 ${isOwn ? 'flex-row-reverse' : ''}">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 rounded-full bg-blue-500 flex items-center justify-center text-white text-sm font-semibold">
                                ${initial}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-600 mb-1 ${isOwn ? 'text-right' : ''}">
                                ${message.user.name}
                            </div>
                            <div class="px-4 py-2 rounded-lg ${isOwn ? 'bg-blue-500 text-white' : 'bg-white border border-gray-200'}">
                                ${escapeHtml(message.content)}
                            </div>
                            <div class="text-xs text-gray-500 mt-1 ${isOwn ? 'text-right' : ''}">
                                ${timeAgo}
                            </div>
                        </div>
                    </div>
                </div>
            `;

                return messageDiv;
            }

            function escapeHtml(text) {
                const div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            function showError(msg) {
                errorMessage.textContent = msg;
                errorMessage.classList.remove('hidden');
                setTimeout(() => errorMessage.classList.add('hidden'), 3000);
            }

            window.Echo.channel('chat')
                .listen('MessageSent', (e) => {
                    const messageElement = createMessageElement(e, e.user.id === currentUserId);
                    messagesDiv.appendChild(messageElement);
                    scrollToBottom();
                });

            chatForm.addEventListener('submit', async (e) => {
                e.preventDefault();

                const content = messageInput.value.trim();
                if (!content) return;

                const submitButton = chatForm.querySelector('button[type="submit"]');
                submitButton.disabled = true;

                try {
                    const response = await fetch('{{ route('chat.store') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                        },
                        body: JSON.stringify({
                            content
                        }),
                    });

                    if (!response.ok) {
                        const data = await response.json();
                        throw new Error(data.errors?.content?.[0] || 'Failed to send message');
                    }

                    const data = await response.json();
                    const messageElement = createMessageElement(data.message, true);
                    messagesDiv.appendChild(messageElement);

                    messageInput.value = '';
                    scrollToBottom();
                } catch (error) {
                    showError(error.message);
                } finally {
                    submitButton.disabled = false;
                    messageInput.focus();
                }
            });

            scrollToBottom();
        </script>
    @endpush
</x-app-layout>
