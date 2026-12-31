/**
 * Notification Dropdown & Polling Script
 */
document.addEventListener('DOMContentLoaded', () => {
    const bellBtn = document.getElementById('notif-bell-btn');
    const dropdownMenu = document.getElementById('notif-dropdown-menu');
    const badge = document.getElementById('notif-badge');

    if (bellBtn && dropdownMenu) {
        bellBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownMenu.style.display = dropdownMenu.style.display === 'block' ? 'none' : 'block';
        });

        document.addEventListener('click', (e) => {
            if (!bellBtn.contains(e.target) && !dropdownMenu.contains(e.target)) {
                dropdownMenu.style.display = 'none';
            }
        });
    }

    // Polling Unread Count every 30 seconds
    const pollUnreadCount = () => {
        if (!badge) return;
        const countUrl = window.BASE_URL ? window.BASE_URL + 'actions/shared/notification-count.php' : 'actions/shared/notification-count.php';
        fetch(countUrl)
            .then(res => res.json())
            .then(data => {
                if (data && typeof data.unread !== 'undefined') {
                    if (data.unread > 0) {
                        badge.textContent = data.unread;
                        badge.style.display = 'inline-block';
                    } else {
                        badge.style.display = 'none';
                    }
                }
            })
            .catch(err => console.error('Notification Polling Error:', err));
    };

    setInterval(pollUnreadCount, 30000);
});
