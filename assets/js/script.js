
function createSnowflake() {

    const snowflake = document.createElement("div");

    snowflake.innerHTML = "❄";

    snowflake.style.position = "fixed";
    snowflake.style.top = "-20px";
    snowflake.style.left = Math.random() * 100 + "vw";
    snowflake.style.color = "white";
    snowflake.style.fontSize = Math.random() * 15 + 10 + "px";
    snowflake.style.pointerEvents = "none";
    snowflake.style.zIndex = "10";

    document.body.appendChild(snowflake);

    let position = -20;

    const speed = Math.random() * 2 + 1;

    const interval = setInterval(() => {

        position += speed;

        snowflake.style.top = position + "px";

        if (position > window.innerHeight) {

            snowflake.remove();
            clearInterval(interval);

        }

    }, 20);
}

setInterval(createSnowflake, 300);


const santaForm = document.getElementById("santaForm");

if (santaForm) {

    santaForm.addEventListener("submit", function(event) {

        const name = santaForm.elements["name"].value.trim();

        const studentId =
            santaForm.elements["student_id"].value.trim();

        const rollNo =
            Number(santaForm.elements["roll_no"].value);

        const email =
            santaForm.elements["email"].value.trim();

        if (!name || !studentId || !rollNo || !email) {

            event.preventDefault();

            alert("Please fill in all details!");

            return;
        }

        if (rollNo < 1 || rollNo > 76) {

            event.preventDefault();

            alert("Roll number must be between 1 and 76!");

            return;
        }

        // Prevent accidental double submission
        const button = santaForm.querySelector(
            'button[type="submit"]'
        );

        button.disabled = true;

        button.textContent = "Registering... 🎅";

    });

}

