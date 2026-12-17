
const params = new URLSearchParams(window.location.search);
const status = params.get("status");

const messages = {
    registered: "Account created successfully! Please log in.",
    invalid: "Incorrect username or password!",
    username_exists: "Username or Gmail already exists!",
    logout: "You have successfully logged out.",
    "Please fill in all required fields.": "Please fill in all required fields.",
    "Invalid email address.": "Invalid email address.",
    "Please enter a valid age.": "Please enter a valid age.",
    "Contact number must contain exactly 11 digits.": "Contact number must contain exactly 11 digits.",
    "Password must be at least 6 characters.": "Password must be at least 6 characters.",
    "Password and Confirm Password do not match.": "Password and Confirm Password do not match.",
    "Please select a valid account role.": "Please select a valid account role.",
    "Username or Gmail already exists. Please use another one.": "Username or Gmail already exists. Please use another one.",
    "Account creation failed. Please try again.": "Account creation failed. Please try again."
};

if (status) {
    alert(messages[status] || status);
}
